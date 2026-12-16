<?php

namespace App\Services;

use App\Models\HrVehicle;
use App\Models\HrVehicleLocationPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HrVehicleLocationPlan
{
    public function save(HrVehicle $vehicle, array $periods, int $revision): void
    {
        DB::transaction(function () use ($vehicle, $periods, $revision) {
            $vehicle = HrVehicle::lockForUpdate()->findOrFail($vehicle->id);
            abort_unless((int) $vehicle->location_revision === $revision, 409, 'Lokalizacje zmieniły się. Odśwież okno.');
            $today = now('Europe/Warsaw')->toDateString();
            $yesterday = now('Europe/Warsaw')->subDay()->toDateString();
            $existing = $vehicle->locationPeriods()->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))->get();
            $originalBounds = $existing->map(fn ($row) => [
                'starts_on' => $row->starts_on->toDateString(),
                'ends_on' => $row->ends_on?->toDateString(),
            ]);
            $kept = [];
            $all = $vehicle->locationPeriods()->get();
            $history = $all->filter(fn ($row) => $row->ends_on && $row->ends_on->toDateString() < $today);
            foreach ($periods as $key => $period) {
                $id = (int) ($period['id'] ?? 0);
                if ($id && ! $all->contains('id', $id)) {
                    throw ValidationException::withMessages(['periods' => 'Nieprawidłowy okres przypisania samochodu.']);
                }
                $storedHistory = $id ? $history->firstWhere('id', $id) : $history->first(fn ($row) => $row->location === $period['location'] && $row->starts_on->toDateString() === $period['starts_on']
                    && $row->ends_on->toDateString() === ($period['ends_on'] ?? null));
                if ($storedHistory) {
                    if ($storedHistory->location !== $period['location']
                        || $storedHistory->starts_on->toDateString() !== $period['starts_on']
                        || $storedHistory->ends_on->toDateString() !== ($period['ends_on'] ?? null)) {
                        throw ValidationException::withMessages(['periods' => 'Zakończona historia przypisań jest chroniona przed zmianami.']);
                    }
                    $kept[] = $key;
                }
            }

            foreach ($existing as $old) {
                // An unchanged current interval keeps its original starting date.
                $match = collect($periods)->search(fn ($p) => (int) ($p['id'] ?? 0) === $old->id
                    && $p['location'] === $old->location && $p['starts_on'] === $old->starts_on->toDateString()
                );
                if ($match !== false) {
                    $old->update(['ends_on' => $periods[$match]['ends_on'] ?? null]);
                    $kept[] = $match;

                    continue;
                }
                if ($old->starts_on->toDateString() < $today) {
                    $replacement = collect($periods)->first(fn ($p) => (int) ($p['id'] ?? 0) === $old->id);
                    $cutoff = $replacement && $replacement['starts_on'] > $today
                        ? Carbon::parse($replacement['starts_on'])->subDay()->toDateString() : $yesterday;
                    $old->update(['ends_on' => $old->ends_on ? min($cutoff, $old->ends_on->toDateString()) : $cutoff]);
                } else {
                    $old->delete();
                }
            }
            foreach ($periods as $key => $period) {
                if (in_array($key, $kept, true)) {
                    continue;
                }
                // New intervals may fill unrecorded past dates. A change to an
                // already tracked current assignment still takes effect from today.
                $implicitReplacement = empty($period['id']) && $originalBounds->contains(fn ($bounds) => $bounds['starts_on'] === $period['starts_on']
                    && $bounds['ends_on'] === ($period['ends_on'] ?? null));
                $start = ($implicitReplacement || $existing->contains('id', (int) ($period['id'] ?? 0)))
                    ? max($period['starts_on'], $today) : $period['starts_on'];
                $end = $period['ends_on'] ?? null;
                if ($end !== null && $end < $start) {
                    throw ValidationException::withMessages(['periods' => 'Zmiana bieżącego przypisania nie może nadpisywać jego minionej części.']);
                }
                $overlap = $vehicle->locationPeriods()
                    ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $start));
                if ($end !== null) {
                    $overlap->whereDate('starts_on', '<=', $end);
                }
                if ($overlap->exists()) {
                    throw ValidationException::withMessages(['periods' => 'Okres koliduje z zapisaną historią lub innym przypisaniem lokalizacji.']);
                }
                HrVehicleLocationPeriod::create(['hr_vehicle_id' => $vehicle->id, 'location' => $period['location'],
                    'starts_on' => $start, 'ends_on' => $period['ends_on'] ?? null]);
            }
            $vehicle->forceFill(['location_revision' => $revision + 1])->save();
        });
    }
}
