#!/bin/sh
set -eu

case "${1:-}" in
    rawdog|elide) export BENCH_ARM="$1" ;;
    *) echo 'Usage: start.sh rawdog|elide [port]' >&2; exit 2 ;;
esac
cd "/work/apps/$BENCH_ARM"
export APP_ENV=production APP_DEBUG=false
exec php artisan octane:swoole --host=127.0.0.1 --port="${2:-8000}" \
    --workers=1 --task-workers=1 --max-requests=10000 --no-interaction
