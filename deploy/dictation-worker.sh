#!/usr/bin/env bash
set -u
child=''
stop() {
    trap - TERM INT
    if [[ -n "$child" ]]; then kill "$child" 2>/dev/null || true; wait "$child" 2>/dev/null || true; fi
    exit 0
}
trap stop TERM INT
while true; do
    php artisan dictation:prune &
    child=$!
    wait "$child" || true
    php artisan queue:work dictation --queue=dictation --sleep=2 --tries=30 --timeout=170 --max-time=300 &
    child=$!
    wait "$child" || true
    sleep 2 &
    child=$!
    wait "$child" || true
done
