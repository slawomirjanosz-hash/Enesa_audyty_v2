<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HrSupervisorSettings
{
    public function lockAndNormalize(array $data, ?User $employee = null): array
    {
        if (array_key_exists('supervisor_id', $data) || array_key_exists('supervisor_ids', $data) || ! empty($data['supervisors_present'])) {
            // Validate hierarchy changes under one consistent lock order, including
            // indirect reporting paths, so concurrent administrators cannot create a cycle.
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);

            return $this->normalize($data, $employee);
        }

        return $data;
    }

    public function sync(User $employee, array $ids): void
    {
        $before = $employee->supervisors()->pluck('users.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        sort($ids);
        if ($before === $ids) {
            return;
        }
        $employee->supervisors()->sync($ids);
        ActivityLog::create(['user_id' => auth()->id(), 'action' => 'updated', 'auditable_type' => User::class,
            'auditable_id' => $employee->id, 'subject_label' => mb_substr('Przełożeni: '.$employee->name, 0, 240),
            'changes' => ['supervisor_ids' => ['old' => $before, 'new' => $ids]]]);
    }

    public function normalize(array $data, ?User $employee = null): array
    {
        if (! array_key_exists('supervisor_id', $data) && ! array_key_exists('supervisor_ids', $data) && empty($data['supervisors_present'])) {
            return $data;
        }
        $primary = (int) ($data['supervisor_id'] ?? 0);
        $explicitList = array_key_exists('supervisor_ids', $data) || ! empty($data['supervisors_present']);
        $ids = $explicitList ? array_map('intval', $data['supervisor_ids'] ?? []) : ($primary ? [$primary] : []);
        $ids = array_values(array_unique($ids));
        if (($ids && ! $primary) || ($primary && ! in_array($primary, $ids, true))) {
            throw ValidationException::withMessages(['supervisor_id' => 'Wybierz osobę zatwierdzającą urlopy spośród zaznaczonych przełożonych.']);
        }
        foreach ($ids as $id) {
            $manager = User::findOrFail($id);
            if (! $manager->is_active || $manager->hasAnyRole(['client_admin', 'client_user'])
                || in_array($data['role'], ['client_admin', 'client_user'], true)
                || ! ($manager->hasRole('superadmin') || $manager->canAny(['hr.leaves.view', 'system.full_access']))) {
                throw ValidationException::withMessages(['supervisor_id' => 'Wybierz aktywnych pracowników z dostępem do urlopów jako przełożonych.']);
            }
        }
        $queue = $ids;
        $visited = [];
        while ($queue) {
            $id = array_shift($queue);
            if ($employee && $id === $employee->id) {
                throw ValidationException::withMessages(['supervisor_id' => 'Przełożeni nie mogą tworzyć zależności prowadzącej do samego pracownika.']);
            }
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;
            $manager = User::find($id);
            if ($manager) {
                array_push($queue, ...$manager->supervisorIds());
            }
        }
        $data['supervisor_id'] = $primary ?: null;
        $data['supervisor_ids'] = $ids;

        return $data;
    }
}
