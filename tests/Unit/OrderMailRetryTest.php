<?php

use App\Modules\Orders\Jobs\SyncOrderMailbox;

test('mailbox uniqueness covers every bounded retry and its backoff', function () {
    $job = new SyncOrderMailbox(1);
    expect($job->tries)->toBe(3)
        ->and($job->uniqueFor)->toBeGreaterThan($job->timeout * $job->tries + array_sum($job->backoff()));
});
