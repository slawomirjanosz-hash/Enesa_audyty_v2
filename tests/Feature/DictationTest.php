<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

test('staff and client shells include one shared dictation tool and allow only same origin microphone access', function () {
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(self), geolocation=(self)');
    expect(substr_count($response->getContent(), '/js/dictation.js?'))->toBe(1);
    foreach (['layouts.client', 'layouts.client-zone'] as $layout) {
        $html = view($layout)->render();
        expect(substr_count($html, '/js/dictation.js?'))->toBe(1);
    }
});

test('standalone questionnaires use the same dictation assets without adding them to public login forms', function () {
    $this->get(route('login'))->assertOk()->assertDontSee('/js/dictation.js', false);
    $html = view('partials.questionnaire-navigation')->render();
    expect($html)->toContain('/js/dictation.js?', '/css/dictation.css?');
});
