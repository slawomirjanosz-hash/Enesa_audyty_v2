<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Models\LegalOrder;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['orders.profile' => 'law', 'orders.real_mail' => false]);
    CompanySettings::create(['name' => 'Test nawigacji', 'enabled_modules' => ['dashboard', 'orders']]);
    Queue::fake();
    $this->navigationUser = User::factory()->create(['is_active' => true]);
    $this->navigationUser->assignRole(Role::findOrCreate('superadmin'));
    $client = Company::create(['name' => 'Klient testowy', 'company_type' => 'client']);
    $this->navigationOrder = LegalOrder::create(['title' => 'Sprawa do kontroli nawigacji', 'company_id' => $client->id, 'owner_id' => $this->navigationUser->id]);
    $this->actingAs($this->navigationUser);
});

test('critical navigation and module styles load in the head and the tabs bar has its height before scripts', function () {
    $pages = ['dashboard' => route('dashboard'), 'orders' => route('orders.index'), 'mine' => route('orders.mine'), 'assistant' => route('orders.home'), 'case' => route('orders.show', [$this->navigationOrder, 'tab' => 'messages'])];
    foreach ($pages as $name => $url) {
        $response = $this->get($url)->assertOk();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xp = new DOMXPath($dom);
        expect($xp->query('//head/link[contains(@href,"workspace-tabs.css")]')->length)->toBe(1)
            ->and($xp->query('//head/style[contains(.,"@view-transition")]')->length)->toBe(1)
            ->and($xp->query('//*[@data-workspace-tabs and not(@hidden)]')->length)->toBe(1)
            ->and($xp->query('//*[@data-workspace-tabs-items]//*[contains(@class,"workspace-tab-title")]')->length)->toBe(1)
            ->and($xp->query('//body/link[contains(@href,"legal-assistant.css") or contains(@href,"workspace-tabs.css")]')->length)->toBe(0);
        if (in_array($name, ['dashboard', 'assistant', 'case'], true)) {
            expect($xp->query('//head/link[contains(@href,"legal-assistant.css")]')->length)->toBe(1);
        } else {
            expect($xp->query('//head/style[contains(.,".orders{max-width")]')->length)->toBe(1);
        }
        if ($directory = getenv('PAGE_NAVIGATION_QA')) {
            file_put_contents($directory.'/'.$name.'.html', $response->getContent());
        }
    }
});

test('the server shows only the requested case section before JavaScript including an invalid tab fallback', function () {
    foreach (['overview', 'tasks', 'messages', 'documents', 'time', 'proceedings', 'history', 'invalid'] as $tab) {
        $selected = $tab === 'invalid' ? 'overview' : $tab;
        $page = $this->get(route('orders.show', [$this->navigationOrder, 'tab' => $tab]))->assertOk();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$page->getContent());
        $xp = new DOMXPath($dom);
        expect($xp->query('//*[@data-case-tab and not(@hidden) and @data-case-tab!="'.$selected.'"]')->length)->toBe(0)
            ->and($xp->query('//*[@data-case-tab="'.$selected.'" and not(@hidden)]')->length)->toBeGreaterThan(0)
            ->and($xp->query('//*[@data-tab-link="'.$selected.'" and @aria-current="page"]')->length)->toBe(1)
            ->and($xp->query('//head/script[contains(.,"initialCaseTab")]')->length)->toBe(1);
    }
});
