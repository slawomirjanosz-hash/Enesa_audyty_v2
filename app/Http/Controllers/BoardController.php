<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\BoardTask;
use App\Models\Project;
use App\Models\Task;
use App\Services\AssignedTaskReport;
use App\Services\AuditorAccessService;
use App\Services\BoardAccessService;
use App\Services\BoardTaskService;
use App\Services\PersonalBoardService;
use App\Services\TaskCompletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BoardController extends Controller
{
    public function index(Request $request, BoardAccessService $access)
    {
        if ($request->user()->hasAnyRole(['client_admin', 'client_user'])) {
            return redirect()->route('client.board', $request->query());
        }
        abort_unless($request->user()->getRoleNames()->isNotEmpty(), 403);

        return view('boards.mine', app(PersonalBoardService::class)->data($request) + ['assignedTaskReport' => app(AssignedTaskReport::class)->forUser($request->user())]);
    }

    public function open(Request $request, string $kind, int $id, BoardAccessService $access)
    {
        $user = $request->user();
        if ($kind === 'task') {
            $entry = Task::findOrFail($id);
            $owner = $entry->project ?? $entry->audit;
            if ($owner) {
                abort_unless($access->view($user, $owner), 403);
            } else {
                $query = app(PersonalBoardService::class)->crm($user);
                if (! app(AuditorAccessService::class)->hasFullViewAccess($user) && ! $user->canAny(['board.team.view', 'crm.tasks.team.manage'])) {
                    $query->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhere('created_by', $user->id)->orWhereHas('participants', fn ($p) => $p->whereKey($user->id)));
                }
                $query->whereKey($entry->id)->firstOrFail();
            }
            $detail = $owner && $entry->scheduleCard && ! $entry->scheduleCard->trashed() ? $entry->scheduleCard : $entry;
        } else {
            $entry = $access->visible($user)->findOrFail($id);
            $owner = $entry->project ?? $entry->audit;
            $detail = $entry;
        }
        $responsible = $detail instanceof BoardTask ? $detail->assignee : $detail->assignedUser;
        $people = collect([$responsible])->filter()->merge($detail->participants)->unique('id');
        $returnUrl = route('board.mine');
        foreach ([$request->query('return_to'), $request->headers->get('referer')] as $candidate) {
            if (! is_string($candidate) || preg_match('/[\\\\\x00-\x20]/', $candidate)) {
                continue;
            }
            $parts = parse_url($candidate);
            if ($parts === false || isset($parts['user']) || isset($parts['pass']) || (isset($parts['host']) && $parts['host'] !== $request->getHost()) || (isset($parts['scheme']) && ! in_array($parts['scheme'], ['http', 'https'], true)) || str_starts_with($candidate, '//')) {
                continue;
            }
            $path = $parts['path'] ?? '';
            if (preg_match('~^/(?:my-board|crm|calendar|companies/\d+|projects/\d+|audits/\d+)/?$~', $path)) {
                $returnUrl = $path.(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
                break;
            }
        }

        return response()->view('boards.task', compact('entry', 'detail', 'owner', 'people', 'returnUrl'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $type, int $id, BoardAccessService $access, BoardTaskService $service)
    {
        $owner = $this->owner($type, $id);
        abort_unless($access->manage($request->user(), $owner), 403);
        $card = $service->save($owner, $this->validated($request), $request->user());

        return response()->json(['id' => $card->id], 201);
    }

    public function update(Request $request, BoardTask $card, BoardAccessService $access, BoardTaskService $service)
    {
        $owner = $card->project ?? $card->audit;
        abort_unless($owner && $access->edit($request->user(), $card), 403);
        $service->save($owner, $this->validated($request, true), $request->user(), $card);

        return response()->json(['saved' => true]);
    }

    public function status(Request $request, BoardTask $card, BoardAccessService $access)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['todo', 'in_progress', 'done'])], 'revision' => ['required', 'integer', 'min:1'], 'confirmation_user_id' => ['sometimes', 'integer']]);

        return DB::transaction(function () use ($request, $card, $access, $data) {
            $card = BoardTask::lockForUpdate()->findOrFail($card->id);
            abort_unless($access->changeStatus($request->user(), $card), 403);
            abort_unless($card->revision === (int) $data['revision'], 409, 'Zadanie zmieniło się w międzyczasie. Odśwież tablicę.');
            if (isset($data['confirmation_user_id'])) {
                app(TaskCompletionService::class)->confirmFor($card, $data['confirmation_user_id'], $data['status'] === 'done', $request->user());
                $card->revision++;
            } else {
                app(TaskCompletionService::class)->apply($card, ['status' => $data['status'], 'revision' => $card->revision + 1], $request->user());
            }
            $card->save();

            return response()->json(['status' => $card->status, 'revision' => $card->revision, 'color' => $card->color()]);
        });
    }

    public function destroy(Request $request, BoardTask $card, BoardAccessService $access)
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $card, $access, $data) {
            $card = BoardTask::lockForUpdate()->findOrFail($card->id);
            $owner = $card->project ?? $card->audit;
            abort_unless($owner && $access->view($request->user(), $owner), 403);
            abort_unless($access->changeStatus($request->user(), $card), 403);
            abort_unless($card->revision === (int) $data['revision'], 409, 'Zadanie zmieniło się w międzyczasie. Odśwież tablicę.');
            $card->delete();
        });

        return response()->json(['deleted' => true]);
    }

    private function owner(string $type, int $id): Project|Audit
    {
        abort_unless(in_array($type, ['project', 'audit'], true), 404);

        return $type === 'project' ? Project::findOrFail($id) : Audit::findOrFail($id);
    }

    private function validated(Request $request, bool $editing = false): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(['todo', 'in_progress', 'done'])],
            'stage_task_id' => ['nullable', 'integer'], 'assigned_to' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'participants' => ['sometimes', 'array', 'max:100'],
            'participants.*' => ['integer', 'distinct'],
            'google_calendar_sync' => ['sometimes', 'boolean'],
            'notify_creator_on_status_change' => ['sometimes', 'boolean'],
            'revision' => [$editing ? 'required' : 'nullable', 'integer', 'min:1'],
        ]);
    }
}
