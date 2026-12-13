#!/bin/sh
set -eu

work=$(pwd)
fixture=$(cd "$(dirname "$0")/fixture" && pwd)
commit=${1:?Pass the full git archive commit}
mkdir "$work/setup-logs" "$work/composer-home" "$work/composer-cache"
export COMPOSER_HOME="$work/composer-home" COMPOSER_CACHE_DIR="$work/composer-cache"
export COMPOSER_NO_INTERACTION=1 APP_ENV=production APP_DEBUG=false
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
stage create python3 "$fixture/prepare.py" create "$commit"
for arm in rawdog elide; do
    if [ "$arm" = elide ]; then
        stage pin-candidate python3 "$fixture/prepare.py" pin "$commit"
    fi
    stage "$arm-composer" php composer.phar update --working-dir="$work/apps/$arm" \
        --no-interaction --prefer-dist --no-plugins --no-scripts --no-dev --optimize-autoloader
done
stage dependency-parity python3 "$fixture/prepare.py" check "$commit"
stage check-extension php "$fixture/check-extension.php"
stage seed php "$fixture/seed.php" apps/rawdog/database/fixture.sqlite
cp apps/rawdog/database/fixture.sqlite apps/elide/database/fixture.sqlite
sha256sum apps/*/database/fixture.sqlite > setup-logs/databases.sha256
for arm in rawdog elide; do
    export BENCH_ARM="$arm"
    cd "$work/apps/$arm"
    for command in package:discover config:cache event:cache route:cache; do
        stage "$arm-${command%:*}-${command#*:}" php artisan "$command" --no-interaction
    done
    if [ "$arm" = elide ]; then
        stage elide-compile php -d memory_limit=1G vendor/bin/elide compile --boot --json
        stage elide-verify php -d memory_limit=1G vendor/bin/elide verify --json
    fi
done
php -r 'echo json_encode(["php"=>PHP_VERSION,"os"=>PHP_OS_FAMILY,"zts"=>PHP_ZTS,
    getenv("OCTANE_EXTENSION")=>phpversion(getenv("OCTANE_EXTENSION")),"pdo"=>PDO::getAvailableDrivers(),
    "jit"=>opcache_get_status(false)["jit"] ?? null], JSON_THROW_ON_ERROR),"\n";' > "$work/runtime.json"
printf 'SETUP-COMPLETE\n'
