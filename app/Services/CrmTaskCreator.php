<?php

namespace App\Services;

use App\Http\Controllers\BoardCollaborationController;
use App\Mail\TaskAssigned;
use App\Models\Company;
use App\Models\CrmOpportunity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class CrmTaskCreator
{
    public function formData(User $user): array
    {
        $access = app(AuditorAccessService::class);
        $canAssignTeam = $access->hasFullAccess($user) || $user->can('crm.tasks.team.manage');
        $opportunities = CrmOpportunity::with('company')->orderByDesc('created_at');
        if ($access->isDelegatedAuditor($user)) {
            $opportunities->where(fn ($query) => $query->where('assigned_to', $user->id)->orWhere('created_by', $user->id)->orWhereHas('relatedUsers', fn ($people) => $people->whereKey($user->id)));
        } else {
            $access->scopeByCompanyAccess($opportunities, $user, 'can_view_dashboard');
        }

        return [
            'users' => $canAssignTeam ? User::where('is_active', true)->whereHas('roles')->whereDoesntHave('roles', fn ($roles) => $roles->whereIn('name', ['client_admin', 'client_user', 'superadmin']))->orderBy('name')->get() : collect([$user]),
            'companies' => $access->scopeByCompanyAccess(Company::clients()->where('status', '!=', 'archived')->orderBy('name'), $user, 'can_view_dashboard', 'id')->get(),
            'taskOpportunities' => $opportunities->get(),
        ];
    }

    public function create(Request $request, string $errorBag = 'taskCreate'): Task
    {
        $canManageTeam = app(AuditorAccessService::class)->hasFullAccess($request->user())
            || $request->user()->can('crm.tasks.team.manage');
        abort_unless($canManageTeam || $request->user()->can('crm.tasks.own.manage'), 403);
        $data = $request->validateWithBag($errorBag, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'crm_opportunity_id' => ['nullable', 'exists:crm_opportunities,id'],
            'offer_id' => ['nullable', 'exists:offers,id'],
            'status' => ['required', 'in:todo,in_progress,done'],
            'priority' => ['required', 'in:low,medium,high'],
            'due_date' => ['nullable', 'date'],
            'scheduled_time' => ['nullable', 'date_format:H:i'],
            'company_context_id' => ['nullable', 'integer', 'exists:companies,id'],
            'participants' => ['nullable', 'array', 'max:100'],
            'participants.*' => ['integer', 'distinct'],
            'google_calendar_sync' => ['sometimes', 'boolean'],
            'notify_creator_on_status_change' => ['sometimes', 'boolean'],
        ]);
        $participants = $data['participants'] ?? [];
        unset($data['participants']);
        $notify = (bool) ($data['notify_creator_on_status_change'] ?? false);
        unset($data['notify_creator_on_status_change']);
        $googleSync = (bool) ($data['google_calendar_sync'] ?? false);
        unset($data['google_calendar_sync']);
        $candidates = BoardCollaborationController::candidates(new Task)->modelKeys();
        if (array_diff($participants, $candidates)) {
            throw ValidationException::withMessages(['participants' => 'Wybierz aktywnych pracowników z dostępem do zadań CRM.'])->errorBag($errorBag);
        }
        unset($data['company_context_id']);
        if (! $canManageTeam) {
            $data['assigned_to'] = $request->user()->id;
        }
        if (! empty($data['assigned_to']) && User::find($data['assigned_to'])?->hasRole('superadmin')) {
            throw ValidationException::withMessages(['assigned_to' => 'Wybierz pracownika.'])->errorBag($errorBag);
        }
        if (! empty($data['crm_opportunity_id']) && ! CrmOpportunity::query()
            ->whereKey($data['crm_opportunity_id'])->where('company_id', $data['company_id'] ?? null)->exists()) {
            throw ValidationException::withMessages(['crm_opportunity_id' => 'Wybrany lead nie należy do wskazanego klienta.'])->errorBag($errorBag);
        }
        $task = DB::transaction(function () use ($data, $participants, $request, $googleSync, $errorBag, $notify) {
            $status = $data['status'];
            $task = Task::create(array_merge($data, ['status' => 'todo', 'created_by' => $request->user()->id]));
            $task->participants()->sync(array_values(array_diff($participants, [$task->assigned_to])));
            app(TaskCompletionService::class)->apply($task, ['status' => $status], $request->user());
            $task->save();
            $task->forceFill(['notify_creator_on_status_change' => $notify])->saveQuietly();
            app(GoogleCalendarTaskService::class)->assign($task, $request->user(), $googleSync, $errorBag);

            return $task;
        });
        if ($task->assigned_to && (int) $task->assigned_to !== $request->user()->id) {
            $assignedUser = $task->assignedUser;
            if ($assignedUser && $assignedUser->email) {
                Mail::to($assignedUser->email)->send(new TaskAssigned($task));
            }
        }

        return $task;
    }
}
