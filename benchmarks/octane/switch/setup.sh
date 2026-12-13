#!/bin/sh
set -eu

work=$(pwd)
here=$(cd "$(dirname "$0")" && pwd)
commit=${1:?Pass the full git archive commit}
mkdir "$work/setup-logs" "$work/composer-home" "$work/composer-cache"
export COMPOSER_HOME="$work/composer-home" COMPOSER_CACHE_DIR="$work/composer-cache"
export COMPOSER_NO_INTERACTION=1 APP_ENV=production APP_DEBUG=false BENCH_ARM=elide
export OCTANE_EXTENSION="${OCTANE_EXTENSION:-swoole}"

stage() {
    log="$work/setup-logs/$1"
    shift
    printf '%s\n' "$@" > "$log.argv"
    code=0
    "$@" > "$log.stdout" 2> "$log.stderr" || code=$?
    printf '%s\n' "$code" > "$log.exit"
    if [ "$code" -ne 0 ]; then
        tail -n 30 "$log.stdout" "$log.stderr" >&2
        exit "$code"
    fi
}

echo '564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de  composer.phar' | sha256sum -c -
stage create python3 -B "$here/prepare.py" create "$commit"
# Install identical dependencies twice. No vendor trees, caches or generated
# files are moved between release roots.
stage A-composer php composer.phar update --working-dir="$work/apps/A" \
    --no-interaction --prefer-dist --no-plugins --no-scripts --no-dev --optimize-autoloader
cp apps/A/composer.lock apps/B/composer.lock
stage B-composer php composer.phar install --working-dir="$work/apps/B" \
    --no-interaction --prefer-dist --no-plugins --no-scripts --no-dev --optimize-autoloader
stage check-extension php check-extension.php
for release in A B; do
    cd "$work/apps/$release"
    for command in package:discover config:cache event:cache route:cache; do
        stage "$release-${command%:*}-${command#*:}" php artisan "$command" --no-interaction
    done
    stage "$release-compile" php -d memory_limit=1G vendor/bin/elide compile --boot --json
    stage "$release-verify" php -d memory_limit=1G vendor/bin/elide verify --json
done
cd "$work"
stage releases python3 -B "$here/prepare.py" record "$commit"
php -r 'echo json_encode(["php"=>PHP_VERSION,"os"=>PHP_OS_FAMILY,"zts"=>PHP_ZTS,
    getenv("OCTANE_EXTENSION")=>phpversion(getenv("OCTANE_EXTENSION")),"pdo"=>PDO::getAvailableDrivers(),
    "jit"=>opcache_get_status(false)["jit"] ?? null], JSON_THROW_ON_ERROR),"\n";' > runtime.json
printf 'SETUP-COMPLETE\n'
