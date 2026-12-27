#!/usr/bin/env bash
# Add dictation to a service with its own existing web startup command.
set -Eeuo pipefail
if [[ "$#" -eq 0 ]]; then exit 64; fi
web_pid=''
dictation_pid=''
stop() {
    trap - TERM INT EXIT
    for pid in "$web_pid" "$dictation_pid"; do
        if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; fi
    done
    wait || true
}
trap stop TERM INT EXIT
"$@" &
web_pid=$!
bash deploy/dictation-worker.sh &
dictation_pid=$!
set +e
wait -n "$web_pid" "$dictation_pid"
status=$?
stop
if [[ "$status" -eq 0 ]]; then status=1; fi
exit "$status"
