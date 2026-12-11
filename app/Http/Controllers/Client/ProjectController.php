<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Services\ClientProjectAccess;
use App\Support\ListSearch;
use App\Support\TableSort;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request, ClientProjectAccess $access): View
    {
        $query = $access->projects($request->user())->select(['id', 'number', 'name', 'status', 'start_date', 'end_date'])->orderBy('name');
        ListSearch::apply($query, $request, ['number', 'name']);
        TableSort::apply($query, $request, ['number' => 'number', 'name' => 'name', 'start' => 'start_date', 'end' => 'end_date']);

        return view('client.projects.index', ['projects' => $query->paginate(20)->withQueryString()]);
    }

    public function show(Request $request, Project $project, ClientProjectAccess $access): View
    {
        $project = $access->projects($request->user())->select(['id', 'number', 'name', 'start_date', 'end_date'])->findOrFail($project->id);
        $tasks = $project->tasks()->select(['id', 'project_id', 'title', 'start_date', 'due_date', 'progress', 'is_milestone', 'depends_on_task_id'])->get();
        $taskIds = $tasks->pluck('id');
        $timelineItems = $tasks->filter(fn ($task) => $task->start_date && $task->due_date)->map(fn ($task) => [
            'id' => 'task-'.$task->id, 'name' => $task->title,
            'start' => $task->start_date->format('Y-m-d'), 'end' => $task->due_date->format('Y-m-d'),
            'progress' => $task->progress, 'is_milestone' => $task->is_milestone,
            'dependencies' => $taskIds->contains($task->depends_on_task_id) ? 'task-'.$task->depends_on_task_id : '',
        ])->values();

        return view('client.projects.show', compact('project', 'tasks', 'timelineItems'));
    }

    public function board(Request $request, ClientProjectAccess $access): View
    {
        $query = Task::query()->whereIn('project_id', $access->projects($request->user())->select('projects.id'))
            ->with(['project' => fn ($q) => $q->select('id', 'number', 'name')])
            ->select(['id', 'project_id', 'title', 'start_date', 'due_date', 'progress', 'is_milestone'])->orderBy('due_date');
        ListSearch::apply($query, $request, ['title'], ['project' => ['number', 'name']]);
        TableSort::apply($query, $request, [
            'title' => 'title', 'start' => 'start_date', 'end' => 'due_date', 'progress' => 'progress',
            'project' => Project::select('name')->whereColumn('projects.id', 'tasks.project_id')->limit(1),
        ]);

        return view('client.projects.board', ['tasks' => $query->paginate(30)->withQueryString()]);
    }
}
