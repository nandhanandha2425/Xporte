#!/usr/bin/env bash
# Cron entry points for Hostinger shared hosting (docs/hostinger-deployment.md §8).
#
# Add both to hPanel → Advanced → Cron Jobs, every minute, using the "Custom" type:
#
#   */1 * * * * /home/uXXXXXX/domains/yourdomain.com/app/deploy/hostinger/cron.sh schedule
#   */1 * * * * /home/uXXXXXX/domains/yourdomain.com/app/deploy/hostinger/cron.sh queue
#
# The scheduler dispatches work; the queue run drains it. `--stop-when-empty --max-time=50` keeps a run inside one
# minute so two invocations never overlap, which shared hosting has no other way to prevent.
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"
LOG="${LOG:-$APP_DIR/storage/logs/cron.log}"

cd "$APP_DIR"

case "${1:-}" in
    schedule)
        "$PHP_BIN" artisan schedule:run >>"$LOG" 2>&1
        ;;
    queue)
        "$PHP_BIN" artisan queue:work --stop-when-empty --max-time=50 --tries=3 >>"$LOG" 2>&1
        ;;
    *)
        echo "usage: $0 {schedule|queue}" >&2
        exit 2
        ;;
esac
