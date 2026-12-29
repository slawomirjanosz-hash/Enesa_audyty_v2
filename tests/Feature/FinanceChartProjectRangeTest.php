<?php

use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Project;
use App\Models\User;
use Spatie\Permission\Models\Role;

test('finance charts receive workspace dates and default seven day resolution without calendar modes', function (string $kind) {
    CompanySettings::create(['name' => 'Zakres projektu', 'enabled_modules' => ['projects', 'audits', 'documents', 'crm']]);
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $company = Company::create(['name' => 'Klient', 'company_type' => 'client', 'status' => 'active']);
    $dates = ['start_date' => '2026-11-23', 'end_date' => '2027-03-16', 'manager_id' => $user->id, 'company_id' => $company->id];
    $workspace = $kind === 'projects'
        ? Project::create($dates + ['number' => 'FIN/RANGE', 'name' => 'Projekt', 'status' => 'active'])
        : Audit::create($dates + ['number' => 'FIN/RANGE', 'title' => 'Audyt', 'status' => 'draft']);
    $workspace->financialEntries()->create(['type' => 'invoice', 'name' => 'Etap', 'amount' => 1000, 'entry_date' => '2026-12-10', 'status' => 'issued', 'created_by' => $user->id]);
    $html = $this->actingAs($user)->get(route($kind.'.show', [$workspace, 'tab' => 'finances']))->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//canvas[@id="project-cashflow-chart" and @data-finance-start="2026-11-23" and @data-finance-end="2027-03-16"]')->length)->toBe(1)
        ->and($xpath->query('//input[@id="cashflow-resolution" and @type="number" and @value="7" and @min="1" and @step="1"]')->length)->toBe(1)
        ->and($xpath->query('//button[contains(@class,"cashflow-mode")]')->length)->toBe(0)
        ->and($xpath->query('//*[@id="cashflow-prev" or @id="cashflow-next"]')->length)->toBe(0);
    expect($xpath->query('//*[@id="cashflow-legend"]//button[@data-cashflow-series and @aria-pressed="true"]')->length)->toBe(7)
        ->and($xpath->query('//*[@id="cashflow-simulation" and @hidden and @role="status"]')->length)->toBe(1)
        ->and($xpath->query('//button[@id="cashflow-reset"]')->length)->toBe(1);
})->with(['projects', 'audits']);
