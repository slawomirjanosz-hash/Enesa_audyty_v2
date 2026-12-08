<?php

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

test('project member picker is collapsed and preserves selected member ids', function () {
    $users = new Collection([
        (new User)->forceFill(['id' => 11, 'name' => 'Anna Kowalska']),
        (new User)->forceFill(['id' => 22, 'name' => 'Jan Nowak']),
    ]);
    $html = view('projects.partials.member-picker', ['users' => $users, 'selectedMembers' => ['22']])->render();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//details[@data-member-picker]')->length)->toBe(1)
        ->and($xpath->query('//details[@data-member-picker and @open]')->length)->toBe(0)
        ->and($xpath->query('//details[@data-member-picker]//input[@name="member_ids[]" and @value="22" and @checked]')->length)->toBe(1)
        ->and($xpath->query('//details[@data-member-picker]//input[@name="member_ids[]" and @value="11" and not(@checked)]')->length)->toBe(1)
        ->and($xpath->query('//details[@data-member-picker]//input[@data-member-search]')->length)->toBe(1)
        ->and($xpath->evaluate('string(//*[@data-member-count])'))->toBe('Wybrano: 1')
        ->and($html)->toContain('<span>Anna Kowalska</span>');
});
