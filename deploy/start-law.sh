#!/usr/bin/env bash
set -Eeuo pipefail
if [[ "${APP_SERVICE_ROLE:-web}" == "worker" ]]; then
    queue_pid=''
    schedule_pid=''
    mail_pid=''
    dictation_pid=''
    stop() {
        trap - TERM INT EXIT
        for pid in "$queue_pid" "$schedule_pid" "$mail_pid" "$dictation_pid"; do
            if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; fi
        done
        wait || true
    }
    trap stop TERM INT EXIT
    php artisan queue:work --queue=orders,default --sleep=3 --tries=1 --timeout=300 &
    queue_pid=$!
    php artisan queue:work --queue=orders-mail --sleep=3 --tries=1 --timeout=300 &
    mail_pid=$!
    php artisan schedule:work &
    schedule_pid=$!
    bash deploy/dictation-worker.sh &
    dictation_pid=$!
    set +e
    wait -n "$queue_pid" "$schedule_pid" "$mail_pid" "$dictation_pid"
    status=$?
    stop
    if [[ "$status" -eq 0 ]]; then status=1; fi
    exit "${status:-1}"
fi
php artisan orders:bootstrap
php artisan document-engine:install-templates
php artisan config:cache
php artisan route:cache
php artisan view:cache
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-2}"
export PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:/app/deploy/php"
exec php artisan serve --no-reload --host=0.0.0.0 --port="${PORT:-8000}"
