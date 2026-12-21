<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\AuditDocumentFolder;
use App\Models\Document;
use App\Models\DocumentUserGrant;
use App\Models\Project;
use App\Models\ProjectDocumentFolder;
use App\Models\User;
use App\Services\WorkspaceDocumentSharing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentUserSharingController extends Controller
{
    public function update(Request $request, string $kind, int $workspace, string $resource, int $id)
    {
        abort_unless(in_array($kind, ['project', 'audit'], true) && in_array($resource, ['folder', 'document'], true), 404);
        $owner = $kind === 'project' ? Project::findOrFail($workspace) : Audit::findOrFail($workspace);
        $service = app(WorkspaceDocumentSharing::class);
        $this->authorize('view', $owner);
        $field = $kind.'_id';
        $class = $resource === 'document' ? Document::class : ($kind === 'project' ? ProjectDocumentFolder::class : AuditDocumentFolder::class);
        $data = $request->validate(['user_ids' => 'sometimes|array|max:500', 'user_ids.*' => 'integer|distinct', 'share_version' => 'required|string|size:64']);
        DB::transaction(function () use ($request, $data, $class, $field, $owner, $service, $id) {
            $target = $class::where($field, $owner->id)->lockForUpdate()->findOrFail($id);
            abort_unless($service->canShare($request->user(), $target), 403, 'Nie masz uprawnienia do udostępniania tego zasobu.');
            abort_unless(hash_equals($service->version($target), $data['share_version']), 409, 'Udostępnienia zostały zmienione. Odśwież stronę i spróbuj ponownie.');
            $existing = $target->userGrants()->pluck('user_id')->all();
            $selected = array_map('intval', $data['user_ids'] ?? []);
            foreach (array_diff($selected, $existing) as $userId) {
                $user = User::find($userId);
                if (! $user || $user->id === $request->user()->id || ! $service->ownerVisible($user, $owner) || $user->getRoleNames()->isEmpty()) {
                    throw ValidationException::withMessages(['user_ids' => 'Wybierz aktywnych użytkowników mających dostęp do tego projektu lub audytu.']);
                }
            }
            $target->userGrants()->whereNotIn('user_id', $selected)->get()->each->delete();
            foreach (array_diff($selected, $existing) as $userId) {
                DocumentUserGrant::create([$service->resourceField($target) => $target->id, 'user_id' => $userId, 'granted_by' => $request->user()->id]);
            }
        });

        return redirect()->route($kind === 'project' ? 'projects.show' : 'audits.show', [$owner, 'tab' => 'documents'])
            ->with('success', 'Udostępnienia użytkownikom zostały zapisane.');
    }
}
