<?php

namespace App\Http\Controllers;

use App\Services\BoardAccessService;
use App\Services\PersonalBoardService;
use App\Services\TaskAccessService;
use App\Services\TaskCompletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TaskArchiveController extends Controller
{
    public function update(Request $request, string $kind, int $id)
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'restore' => ['required', 'boolean']]);
        abort_unless(in_array($kind, ['board', 'crm'], true), 404);

        return DB::transaction(function () use ($request, $kind, $id, $data) {
            $query = $kind === 'crm' ? app(PersonalBoardService::class)->crm($request->user()) : app(BoardAccessService::class)->visible($request->user());
            if ($data['restore']) {
                app(TaskAccessService::class)->scopeArchive($query->onlyTrashed(), $request->user());
            }
            $task = $query->lockForUpdate()->findOrFail($id);
            abort_if($request->user()->hasAnyRole(['client_admin', 'client_user']), 403);
            abort_unless(app(TaskAccessService::class)->canArchive($request->user(), $task), 403);
            $field = $kind === 'board' ? 'revision' : 'board_revision';
            abort_unless((int) $task->$field === (int) $data['revision'], 409, 'Zadanie zmieniło się. Odśwież stronę.');
            if ($kind === 'board') {
                if ($data['restore']) {
                    app(TaskCompletionService::class)->participantsChanged($task);
                }
                $task->update(['revision' => $task->revision + 1]);
            } else {
                if ($data['restore']) {
                    app(TaskCompletionService::class)->participantsChanged($task);
                }
                $task->update(['deleted_by' => $data['restore'] ? null : $request->user()->id]);
            }
            $data['restore'] ? $task->restore() : $task->delete();

            return response()->json(['saved' => true]);
        });
    }
}
