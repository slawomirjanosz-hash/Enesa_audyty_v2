<?php

namespace App\Http\Controllers;

use App\Models\BoardTask;
use App\Models\Task;
use App\Models\User;
use App\Services\BoardAccessService;
use App\Services\PersonalBoardService;
use App\Services\TaskCompletionService;
use App\Services\TaskParticipantService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BoardCollaborationController extends Controller
{
    public static function candidates(BoardTask|Task $card)
    {
        if ($card instanceof BoardTask) {
            if ($card->isCalendarEntry()) {
                return collect([$card->assignee])->filter();
            }
            $owner = $card->project ?? $card->audit;

            return collect([$owner->manager])->filter()->merge($owner->members)->unique('id')
                ->filter(fn ($u) => $u->is_active && ! $u->hasAnyRole(['client_admin', 'client_user', 'superadmin']) && app(BoardAccessService::class)->view($u, $owner));
        }

        return User::where('is_active', true)->whereDoesntHave('roles', fn ($r) => $r->whereIn('name', ['client_admin', 'client_user', 'superadmin']))->with(['roles.permissions', 'permissions'])->orderBy('name')->get()
            ->filter(fn ($u) => $u->hasRole('superadmin') || $u->canAny(['system.full_access', 'crm.view', 'crm.tasks.own.manage', 'crm.tasks.team.manage']));
    }

    public function participants(Request $request, string $kind, int $id)
    {
        abort_unless(in_array($kind, ['board', 'crm']), 404);
        $data = $request->validate(['participants' => 'present|array|max:100', 'participants.*' => 'integer|distinct', 'revision' => 'required|integer|min:1']);

        return DB::transaction(function () use ($request, $kind, $id, $data) {
            $card = $kind === 'board' ? BoardTask::lockForUpdate()->findOrFail($id) : app(PersonalBoardService::class)->crm($request->user())->lockForUpdate()->findOrFail($id);
            abort_unless($kind === 'board' ? app(BoardAccessService::class)->changeStatus($request->user(), $card) : Gate::allows('update', $card), 403);
            abort_unless(app(TaskCompletionService::class)->canManagePeople($card, $request->user()), 403);
            $revision = $kind === 'board' ? 'revision' : 'board_revision';
            abort_unless((int) $card->$revision === (int) $data['revision'], 409, 'Zadanie zmieniło się. Odśwież tablicę.');
            app(TaskParticipantService::class)->sync($card, $data['participants'], $request->user());
            if ($kind === 'board') {
                $card->revision++;
            } else {
                $card->board_revision = (int) $card->board_revision + 1;
            }
            $card->save();

            return response()->json(['saved' => true]);
        });
    }

    public function crmStatus(Request $request, Task $task)
    {
        abort_unless(app(PersonalBoardService::class)->crm($request->user())->whereKey($task->id)->exists(), 404);
        $this->authorize('changeStatus', $task);
        $data = $request->validate(['status' => ['required', Rule::in(['todo', 'in_progress', 'done'])], 'revision' => 'required|integer|min:1', 'confirmation_user_id' => 'sometimes|integer']);

        return DB::transaction(function () use ($task, $data, $request) {
            $task = app(PersonalBoardService::class)->crm($request->user())->lockForUpdate()->findOrFail($task->id);
            $this->authorize('changeStatus', $task);
            abort_unless((int) $task->board_revision === (int) $data['revision'], 409, 'Zadanie zmieniło się. Odśwież tablicę.');
            if (isset($data['confirmation_user_id'])) {
                app(TaskCompletionService::class)->confirmFor($task, $data['confirmation_user_id'], $data['status'] === 'done', $request->user());
            } else {
                app(TaskCompletionService::class)->apply($task, ['status' => $data['status']], $request->user());
            }
            $task->save();
            $color = $task->status === 'done' ? 'green' : ($task->due_date?->lt(today()) ? 'red' : ($task->status === 'in_progress' ? 'orange' : 'gray'));

            return response()->json(['status' => $task->status, 'revision' => $task->board_revision, 'color' => $color]);
        });
    }
}
