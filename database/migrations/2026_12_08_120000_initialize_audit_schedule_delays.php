<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tasks')->whereNotNull('audit_id')->whereNull('project_id')->whereNull('schedule_completed_on')
            ->where(fn ($q) => $q->where('progress', '>=', 100)->orWhere('status', 'done'))
            ->update(['schedule_completed_on' => DB::raw('due_date')]);
        DB::table('tasks')->whereNotNull('audit_id')->whereNull('project_id')->whereNotNull('depends_on_task_id')->whereNull('schedule_dependency_anchor')
            ->orderBy('id')->chunkById(500, function ($tasks) {
                $parents = DB::table('tasks')->whereIn('id', $tasks->pluck('depends_on_task_id'))->get()->keyBy('id');
                foreach ($tasks as $task) {
                    $parent = $parents->get($task->depends_on_task_id);
                    if ($parent && $parent->audit_id === $task->audit_id && $parent->project_id === null) {
                        DB::table('tasks')->where('id', $task->id)->update(['schedule_dependency_anchor' => $parent->due_date]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Keep historical completion dates and recorded shifts if application code is rolled back.
    }
};
