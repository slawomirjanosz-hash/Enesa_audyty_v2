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
    php artisan calendar:sync-google &
    child=$!
    wait "$child" || echo 'Google calendar synchronization failed.' >&2
    sleep 300 &
    child=$!
    wait "$child" || true
done
