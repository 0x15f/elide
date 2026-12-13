#!/bin/sh
set -eu

# Resolve the deployment link once. Octane and its child must keep this
# physical working directory even when the next launch uses another release.
test -L /tmp/current
cd -P /tmp/current
case "$(pwd -P)" in
    /work/apps/A|/work/apps/B) ;;
    *) echo 'Unexpected Octane release directory' >&2; exit 2 ;;
esac
export APP_ENV=production APP_DEBUG=false BENCH_ARM=elide
exec php artisan octane:swoole --host=127.0.0.1 --port="${1:?Pass the server port}" \
    --workers=1 --task-workers=1 --max-requests=10000 --no-interaction
