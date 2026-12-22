<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\BoardAccessService;
use App\Services\PersonalBoardService;
use App\Services\TaskAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TaskDeletionController extends Controller
{
    public function destroy(Request $request, string $kind, int $id)
    {
        abort_if($request->user()->hasAnyRole(['client_admin', 'client_user']) || $request->user()->hasFullReadOnlyAccess(), 403);
        abort_unless(in_array($kind, ['board', 'crm'], true), 404);
        $data = $request->validate(['revision' => 'required|integer|min:1']);

        DB::transaction(function () use ($request, $kind, $id, $data) {
            $query = $kind === 'crm'
                ? app(PersonalBoardService::class)->crm($request->user())
                : app(BoardAccessService::class)->visible($request->user());
            $task = app(TaskAccessService::class)->scopeWithArchiveVisibility($query->withTrashed(), $request->user())->lockForUpdate()->findOrFail($id);
            abort_unless(app(TaskAccessService::class)->canDelete($request->user(), $task), 403);
            $revision = $kind === 'crm' ? 'board_revision' : 'revision';
            abort_unless((int) $task->$revision === (int) $data['revision'], 409, 'Zadanie zmieniło się. Odśwież stronę.');
            ActivityLog::create(['user_id' => $request->user()->id, 'action' => 'deleted', 'auditable_type' => $task::class, 'auditable_id' => $task->id, 'subject_label' => 'Trwale usunięte zadanie: '.$task->title]);
            $task->participants()->detach();
            $task->forceDelete();
        });

        return $request->expectsJson() ? response()->json(['deleted' => true]) : back()->with('success', 'Zadanie zostało trwale usunięte.');
    }
}
