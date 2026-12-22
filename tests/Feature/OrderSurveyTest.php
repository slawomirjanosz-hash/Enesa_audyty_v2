<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Jobs\AnalyzeOrderMessage;
use App\Modules\Orders\Jobs\GenerateOrderSurvey;
use App\Modules\Orders\Jobs\SendOrderReply;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Models\OrderSurvey;
use App\Modules\Orders\Services\OrderCaseContext;
use App\Modules\Orders\Services\OrderSurveyGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function surveyCase(): array
{
    $owner = User::factory()->create(['is_active' => true])->assignRole(Role::findOrCreate('superadmin'));
    $client = Company::create(['name' => 'Klient testowy', 'company_type' => 'client', 'status' => 'active', 'is_owner' => false]);
    $order = LegalOrder::create(['title' => 'PRIVATE_CASE_TITLE', 'description' => 'INTERNAL_CASE_SECRET', 'company_id' => $client->id, 'owner_id' => $owner->id, 'status' => 'active']);
    $task = $order->tasks()->create(['title' => 'Umowa', 'assigned_to' => $owner->id, 'status' => 'todo']);

    return [$owner, $order, $task];
}

function surveyDraft($test, $owner, $order, $task): OrderSurvey
{
    $test->actingAs($owner)->post(route('orders.surveys.store', [$order, $task]), ['instructions' => "Dane kupującego?\nJaki jest VIN?", 'mode' => 'manual'])->assertRedirect();

    return OrderSurvey::where('legal_order_task_id', $task->id)->latest('id')->firstOrFail();
}

function surveyPublish($test, $owner, $order, $task, $survey): OrderSurvey
{
    $test->actingAs($owner)->put(route('orders.surveys.update', [$order, $task, $survey]), ['title' => 'Dane do umowy', 'intro' => 'Prosimy o odpowiedzi.',
        'questions' => [['label' => 'VIN', 'type' => 'short', 'required' => 1], ['label' => 'Sposób zapłaty', 'type' => 'choice', 'options' => "Przelew\nGotówka", 'required' => 1]],
        'intent' => 'publish', 'days' => 14, 'confirm_publish' => 1])->assertSessionHasNoErrors();

    return $survey->fresh();
}

beforeEach(function () {
    config(['orders.profile' => 'general', 'orders.real_mail' => false, 'orders.ai.provider' => 'anthropic', 'orders.ai.model' => 'test-model', 'orders.ai.api_key' => 'test-secret']);
    CompanySettings::create(['name' => 'Kancelaria testowa', 'enabled_modules' => ['dashboard', 'orders']]);
    OrderAiSetting::create(['id' => 1, 'enabled' => true]);
    Queue::fake();
    Http::preventStrayRequests();
});

test('dictated questions produce an editable AI draft without publishing a link or sending mail', function () {
    [$owner, $order, $task] = surveyCase();
    $this->actingAs($owner)->get(route('orders.surveys.create', [$order, $task]))->assertOk()->assertSee('Podyktuj pytania')->assertSee('order-survey.js');
    $this->post(route('orders.surveys.store', [$order, $task]), ['instructions' => 'Zapytaj o VIN i sposób zapłaty.', 'mode' => 'ai'])->assertRedirect();
    $survey = OrderSurvey::firstOrFail();
    expect($survey->public_token)->toBeNull()->and($survey->status)->toBe('queued');
    Queue::assertPushed(GenerateOrderSurvey::class, 1);
    Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode(['title' => 'Dane do umowy', 'intro' => 'Prosimy o odpowiedzi.', 'questions' => [['label' => 'Podaj VIN', 'type' => 'short', 'help' => '', 'required' => true, 'options' => []]]])]]])]);
    $job = new GenerateOrderSurvey($survey->id);
    $job->handle(new OrderSurveyGenerator);
    $job->handle(new OrderSurveyGenerator);
    expect($survey->fresh()->status)->toBe('draft')->and($survey->fresh()->questions[0]['id'])->toBe('q1')->and($survey->fresh()->public_token)->toBeNull();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['output_config']['format']['type'] === 'json_schema' && str_contains($r['messages'][0]['content'], 'Zapytaj o VIN'));
    $this->get(route('orders.surveys.edit', [$order, $task, $survey]))->assertOk()->assertSee('Podaj VIN')->assertSee('Sprawdziłem pytania');
    expect(OrderMessage::count())->toBe(0);
    Queue::assertNotPushed(SendOrderReply::class);
});

test('publication saves the reviewed questions atomically and encrypts the link token', function () {
    [$owner, $order, $task] = surveyCase();
    $survey = surveyDraft($this, $owner, $order, $task);
    OrderAiSetting::current()->update(['enabled' => false]);
    $this->put(route('orders.surveys.update', [$order, $task, $survey]), ['title' => 'Ankieta', 'questions' => $survey->questions, 'intent' => 'publish', 'days' => 14])->assertSessionHasErrors('confirm_publish');
    expect($survey->fresh()->public_token)->toBeNull();
    $survey = surveyPublish($this, $owner, $order, $task, $survey);
    expect($survey->questions[0]['label'])->toBe('VIN')->and($survey->status)->toBe('published')->and(strlen($survey->public_token))->toBe(64);
    expect(DB::table('legal_order_surveys')->value('public_token'))->not->toBe($survey->public_token);
    expect($survey->toArray())->not->toHaveKeys(['public_token', 'token_hash']);
    $this->get(route('orders.surveys.edit', [$order, $task, $survey]))->assertOk()->assertSee('Skopiuj link');
    $this->put(route('orders.surveys.update', [$order, $task, $survey]), ['title' => 'Zmienione', 'questions' => $survey->questions])->assertStatus(422);
    expect($survey->fresh()->title)->toBe('Dane do umowy');
    Queue::assertNotPushed(GenerateOrderSurvey::class);
});

test('guest answers appear in the same case once and remain private after submission', function () {
    [$owner, $order, $task] = surveyCase();
    $survey = surveyPublish($this, $owner, $order, $task, surveyDraft($this, $owner, $order, $task));
    auth()->logout();
    $url = $survey->publicUrl();
    $this->get($url)->assertOk()->assertSee('VIN')->assertDontSee('PRIVATE_CASE_TITLE')->assertDontSee('INTERNAL_CASE_SECRET')->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private');
    $payload = ['respondent_name' => 'Odbiorca testowy', 'answers' => ['q1' => 'PRIVATE-ANSWER-VIN', 'q2' => 'Przelew']];
    $this->post($url, $payload)->assertRedirect($url);
    $this->post($url, array_replace($payload, ['respondent_name' => 'Nadpisanie']))->assertRedirect($url);
    expect($survey->fresh()->respondent_name)->toBe('Odbiorca testowy')->and($survey->fresh()->answers['q1'])->toBe('PRIVATE-ANSWER-VIN');
    $message = $order->messages()->firstOrFail();
    expect($message->body)->toContain('PRIVATE-ANSWER-VIN')->and($message->mailbox_id)->toBeNull()->and($message->analysis_status)->toBe('pending');
    expect($order->messages()->count())->toBe(1)->and($order->events()->where('kind', 'survey_response')->count())->toBe(1);
    Queue::assertPushed(AnalyzeOrderMessage::class, 1);
    Queue::assertNotPushed(SendOrderReply::class);
    $this->get($url)->assertOk()->assertSee('Odpowiedzi zostały zapisane')->assertDontSee('PRIVATE-ANSWER-VIN')->assertDontSee('name="answers', false);
    $this->actingAs($owner)->get(route('orders.surveys.edit', [$order, $task, $survey]))->assertOk()->assertSee('PRIVATE-ANSWER-VIN');
    expect((new OrderCaseContext)->forOrder($order)['survey_answers'][0]['answers'][0]['answer'])->toBe('PRIVATE-ANSWER-VIN');
});

test('public answer validation rejects unknown fields missing required values and invalid choices', function () {
    [$owner, $order, $task] = surveyCase();
    $survey = surveyPublish($this, $owner, $order, $task, surveyDraft($this, $owner, $order, $task));
    auth()->logout();
    $this->post($survey->publicUrl(), ['respondent_name' => 'Osoba', 'answers' => ['q1' => '', 'q2' => 'Nieznana opcja', 'foreign' => 'injection']])->assertSessionHasErrors(['answers', 'answers.q1', 'answers.q2']);
    expect($survey->fresh()->submitted_at)->toBeNull()->and($order->messages()->count())->toBe(0);
    $this->post($survey->publicUrl(), ['respondent_name' => 'Osoba', 'answers' => ['q1' => '<script>alert(1)</script>', 'q2' => 'Gotówka']])->assertRedirect();
    $this->actingAs($owner)->get(route('orders.surveys.edit', [$order, $task, $survey]))->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
});

test('links stop working when revoked expired or their task is removed', function (string $mode) {
    [$owner, $order, $task] = surveyCase();
    $survey = surveyPublish($this, $owner, $order, $task, surveyDraft($this, $owner, $order, $task));
    $url = $survey->publicUrl();
    match ($mode) {
        'expired' => $survey->update(['expires_at' => now()->subMinute()]),
        'revoked' => $this->post(route('orders.surveys.revoke', [$order, $task, $survey]), ['confirm_revoke' => 1])->assertRedirect(),
        'deleted' => $task->delete(),
        'closed' => $order->update(['status' => 'completed']),
        'module' => CompanySettings::first()->update(['enabled_modules' => ['dashboard']]),
    };
    auth()->logout();
    $this->get($url)->assertStatus(410);
    $this->post($url, ['respondent_name' => 'Osoba', 'answers' => ['q1' => 'VIN', 'q2' => 'Przelew']])->assertStatus(410);
    expect($order->messages()->count())->toBe(0);
})->with(['expired', 'revoked', 'deleted', 'closed', 'module']);

test('survey access cannot cross case boundaries or bypass management permissions', function () {
    [$owner, $order, $task] = surveyCase();
    $survey = surveyDraft($this, $owner, $order, $task);
    $staff = User::factory()->create(['is_active' => true])->assignRole(Role::findOrCreate('lawyer'));
    $staff->givePermissionTo(Permission::findOrCreate('orders.view'));
    $this->actingAs($staff)->get(route('orders.surveys.edit', [$order, $task, $survey]))->assertNotFound();
    $order->members()->attach($staff);
    $this->get(route('orders.surveys.create', [$order, $task]))->assertForbidden();
    $this->get(route('orders.surveys.edit', [$order, $task, $survey]))->assertOk()->assertDontSee('name="intent"', false);
    $this->put(route('orders.surveys.update', [$order, $task, $survey]), [])->assertForbidden();
    [$otherOwner, $other, $otherTask] = surveyCase();
    $this->actingAs($owner)->get(route('orders.surveys.edit', [$order, $otherTask, $survey]))->assertNotFound();
    $this->get(route('orders.surveys.edit', [$other, $task, $survey]))->assertNotFound();
});

test('queued generation rechecks removed tasks and gracefully permits manual recovery after invalid AI output', function () {
    [$owner, $order, $task] = surveyCase();
    $survey = OrderSurvey::create(['legal_order_id' => $order->id, 'legal_order_task_id' => $task->id, 'created_by' => $owner->id, 'title' => 'Ankieta', 'instructions' => 'Zapytaj o VIN.', 'status' => 'queued']);
    Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => '{invalid']]])]);
    (new GenerateOrderSurvey($survey->id))->handle(new OrderSurveyGenerator);
    expect($survey->fresh()->status)->toBe('failed')->and($survey->fresh()->public_token)->toBeNull();
    $this->actingAs($owner)->get(route('orders.surveys.edit', [$order, $task, $survey]))->assertOk()->assertSee('ułożyć je ręcznie');
    $survey->update(['status' => 'queued']);
    $task->delete();
    Http::fake();
    (new GenerateOrderSurvey($survey->id))->handle(new OrderSurveyGenerator);
    expect($survey->fresh()->status)->toBe('failed');
    Http::assertNothingSent();
});

test('a recipient who is logged into another module can use the public link without gaining case access', function () {
    [$owner, $order, $task] = surveyCase();
    $survey = surveyPublish($this, $owner, $order, $task, surveyDraft($this, $owner, $order, $task));
    $recipient = User::factory()->create(['is_active' => true])->assignRole(Role::findOrCreate('employee'));
    $this->actingAs($recipient)->get($survey->publicUrl())->assertOk()->assertSee('VIN')->assertDontSee('PRIVATE_CASE_TITLE');
    $this->get(route('orders.surveys.edit', [$order, $task, $survey]))->assertForbidden();
});
