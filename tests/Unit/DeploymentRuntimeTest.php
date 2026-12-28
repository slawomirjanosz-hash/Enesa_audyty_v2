<?php

test('deployment starts concurrent workers without reload and warms runtime caches', function () {
    $root = dirname(__DIR__, 2);
    $railpack = json_decode(file_get_contents($root.'/railpack.json'), true, 512, JSON_THROW_ON_ERROR);
    $nixpacks = file_get_contents($root.'/nixpacks.toml');
    preg_match('/^cmd = \'(.*)\'$/m', $nixpacks, $matches);
    foreach ([$railpack['deploy']['startCommand'], $matches[1]] as $command) {
        expect($command)->toBe('bash deploy/start.sh');
    }
    $script = file_get_contents($root.'/deploy/start.sh');
    expect($script)->toContain('PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-2}"')
        ->toContain('bash deploy/web.sh', 'php artisan documents:prepare-storage')
        ->toContain('php artisan config:cache', 'php artisan route:cache', 'php artisan view:cache')
        ->toContain('PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:/app/deploy/php"')
        ->toContain('bash deploy/task-reminder-worker.sh', 'bash deploy/google-calendar-worker.sh', 'wait -n', 'trap stop TERM INT EXIT');
    expect(strpos($script, 'php artisan migrate --force'))->toBeLessThan(strpos($script, 'bash deploy/task-reminder-worker.sh'));
    expect(file_get_contents($root.'/deploy/web.sh'))->toContain('exec frankenphp run');
    expect(file_get_contents($root.'/deploy/Caddyfile'))->toContain('php_server', '/app/public', ':{$PORT:8000}');
    expect(file_get_contents($root.'/Dockerfile.documents'))->toContain('FROM dunglas/frankenphp:1-php8.3-bookworm');
});
