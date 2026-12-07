@if(! $archivedBoard && \App\Models\CompanySettings::moduleIsEnabled('crm') && (app(\App\Services\AuditorAccessService::class)->hasFullAccess(auth()->user()) || auth()->user()->canAny(['crm.tasks.own.manage', 'crm.tasks.team.manage'])))
    @include('crm.task-create-modal', app(\App\Services\CrmTaskCreator::class)->formData(auth()->user()) + ['taskCreateReturnToBoard' => true])
    @if($errors->taskCreate->any())<script>document.getElementById('modal-task').style.display='flex';</script>@endif
@endif
