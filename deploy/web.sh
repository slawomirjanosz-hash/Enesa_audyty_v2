#!/usr/bin/env bash
set -Eeuo pipefail
export PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:/app/deploy/php"
exec frankenphp run --config /app/deploy/Caddyfile --adapter caddyfile
