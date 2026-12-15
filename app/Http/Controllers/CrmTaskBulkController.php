<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\PersonalBoardService;
use App\Services\TaskCompletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CrmTaskBulkController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validateWithBag('bulkTasks', [
            'action' => ['required', Rule::in(['archive', 'delete'])],
            'task_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'task_ids.*' => ['required', 'integer', 'distinct'],
            'revisions' => ['required', 'array'],
            'revisions.*' => ['required', 'integer', 'min:1'],
            'confirm' => ['required', 'accepted'],
        ]);
        if ($data['action'] === 'delete') {
            abort_unless(TaskDeletionController::administrator($request->user()), 403);
        }
        DB::transaction(function () use ($request, $data): void {
            $tasks = app(PersonalBoardService::class)->crm($request->user())->whereIn('id', $data['task_ids'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($tasks->count() === count($data['task_ids']), 404);
            foreach ($tasks as $task) {
                abort_unless(isset($data['revisions'][$task->id]) && (int) $task->board_revision === (int) $data['revisions'][$task->id], 409, 'Jedno z zadań zostało zmienione. Odśwież listę.');
                if ($data['action'] === 'archive') {
                    Gate::forUser($request->user())->authorize('delete', $task);
                    if (! app(TaskCompletionService::class)->complete($task)) {
                        throw ValidationException::withMessages(['action' => 'Zadanie „'.$task->title.'” nie jest wykonane i potwierdzone przez wszystkich.'])->errorBag('bulkTasks');
                    }
                }
            }
            foreach ($tasks as $task) {
                if ($data['action'] === 'archive') {
                    $task->update(['deleted_by' => $request->user()->id]);
                    $task->delete();
                } else {
                    ActivityLog::create(['user_id' => $request->user()->id, 'action' => 'deleted', 'auditable_type' => $task::class, 'auditable_id' => $task->id, 'subject_label' => 'Trwale usunięte zadanie: '.$task->title]);
                    $task->participants()->detach();
                    $task->forceDelete();
                }
            }
        });

        return redirect()->route('crm.index', ['tab' => 'tasks'])->with('success', $data['action'] === 'archive' ? 'Zaznaczone zadania zostały zarchiwizowane.' : 'Zaznaczone zadania zostały trwale usunięte.');
    }
}
