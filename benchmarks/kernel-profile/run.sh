#!/usr/bin/env bash
# Run from a checkout containing the pinned commit. Accept only a fresh work directory.
set -euo pipefail
[[ $# == 2 && $1 == --profile && $2 == /* && ! -e $2 ]] || exit 64
[[ $(uname -sm) == 'Linux x86_64' ]] || exit 65
revision=a7e952c017fa1eacbd1c47b7aa8d67f56e8212d0
source_dir=$(cd "$(dirname "$0")" && pwd)
work=$2
mkdir -m 700 "$work"
mkdir "$work"/{results,context,app} "$work/app/benchmarks"
stage=source
trap 'printf "%s\n" "$stage" > "$work/results/stage"' EXIT
git archive "$revision" src bin composer.json | tar xf - -C "$work/app"
git show "$revision:tools/confirmation/originals/application.php" > "$work/app/benchmarks/application.php"
git show "$revision:docs/experiments/results/kernel-b22-vs-alpha4/fixture/sdk-composer.lock" > "$work/app/composer.lock"
git show "$revision:tools/confirmation/oci/Dockerfile.prototype" > "$work/context/Dockerfile"
cp "$source_dir"/{sampler.php,profile.py} "$work/"
cd "$work"
sha256sum -c - <<'HASHES'
64191b402fea03884339b7adc457bbe321b1f942410c5d9601fa31fd21b377ef  app/benchmarks/application.php
65c15211a471d3eea56882d3f72739194a2848d845f32d9e74a9008f363e31e7  app/composer.lock
45a21dc6fdb7305c2b2b45dc0f5e9f3d47fb67e08d6f4f6c166e972b7126ec10  context/Dockerfile
HASHES
stage=build
cat "$source_dir/Dockerfile.append" >> context/Dockerfile
curl -fsSL --proto '=https' --max-time 60 https://pecl.php.net/get/excimer-1.2.6.tgz -o context/excimer-1.2.6.tgz
curl -fsSL --proto '=https' --max-time 60 https://getcomposer.org/download/2.11.4/composer.phar -o composer.phar
sha256sum -c - <<'HASHES'
7b5fe1f68f2b1a62bd0394d4bf165eafe6b7ceb3fc20ab885e733d356db0d034  context/excimer-1.2.6.tgz
564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de  composer.phar
HASHES
sha256sum context/* composer.phar profile.py sampler.php app/composer.lock > results/inputs.sha256
docker build --platform linux/amd64 --iidfile results/image context
image=$(cat results/image)
stage=dependencies
# The host owns the mode-0700 work tree. Match that uid without granting
# the offline sampler capabilities to bypass filesystem permissions.
owner="$(id -u):$(id -g)"
docker run --rm --user "$owner" -e HOME=/tmp --entrypoint php -v "$work/app:/work/app" -v "$work/composer.phar:/work/composer.phar:ro" \
  -w /work/app "$image" /work/composer.phar install --no-plugins --no-scripts --no-interaction --prefer-dist
stage=sampler
docker run --rm --user "$owner" --network none --read-only --cap-drop ALL --security-opt no-new-privileges --cpus 1 --memory 1g \
  --tmpfs /tmp:rw,nosuid,nodev,size=256m -v "$work:/work:ro" -v "$work/results:/work/results" \
  -w /work "$image" -B profile.py
stage=completed
