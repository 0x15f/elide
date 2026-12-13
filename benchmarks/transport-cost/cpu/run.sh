#!/usr/bin/env bash
# Additional task CPU measurements on the same three transport controls.
set -euo pipefail
[[ $# == 2 && $1 == --cpu && $2 == /* && ! -e $2 ]] || exit 64
[[ "$(uname -sm)" == 'Linux x86_64' ]] || exit 65
work=$2
source_dir=$(cd "$(dirname "$0")" && pwd)
revision=3eb78bb6d0137dceaca165ffe070c0244fbf45bc
mkdir -m 700 "$work"
mkdir -p "$work"/{context,results,app/benchmarks/transport-cost/cpu,app/tools/confirmation/originals}
stage=source
trap 'printf "%s\n" "$stage" > "$work/results/stage"' EXIT
git rev-parse HEAD > "$work/results/diagnostic-commit"
git archive "$revision" src bin composer.json | tar -xf - -C "$work/app"
git show "$revision:tools/confirmation/originals/application.php" > "$work/app/benchmarks/application.php"
git show "$revision:tools/confirmation/originals/http.php" > "$work/app/tools/confirmation/originals/http.php"
git show "$revision:docs/experiments/results/kernel-b22-vs-alpha4/fixture/sdk-composer.lock" > "$work/app/composer.lock"
git show "$revision:tools/confirmation/oci/Dockerfile.prototype" > "$work/context/Dockerfile"
cp "$source_dir"/../{diagnose.py,linux.py} "$work/app/benchmarks/transport-cost/"
cp "$source_dir"/{cpu.py,snapshot.php,run.sh} "$work/app/benchmarks/transport-cost/cpu/"
cd "$work"
sha256sum -c - <<'HASHES'
64191b402fea03884339b7adc457bbe321b1f942410c5d9601fa31fd21b377ef  app/benchmarks/application.php
f650bc0e1b750b950eeeed2d6126291739d3247b8ccd9dedf12a03803d1d094d  app/tools/confirmation/originals/http.php
65c15211a471d3eea56882d3f72739194a2848d845f32d9e74a9008f363e31e7  app/composer.lock
45a21dc6fdb7305c2b2b45dc0f5e9f3d47fb67e08d6f4f6c166e972b7126ec10  context/Dockerfile
HASHES
stage=build
curl -fsSL --proto '=https' --max-time 60 https://getcomposer.org/download/2.11.4/composer.phar -o composer.phar
echo '564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de  composer.phar' | sha256sum -c -
sha256sum context/Dockerfile composer.phar app/composer.lock \
    app/benchmarks/transport-cost/{diagnose.py,linux.py,cpu/cpu.py,cpu/run.sh,cpu/snapshot.php} > results/inputs.sha256
docker build --platform linux/amd64 --iidfile results/image context
image=$(cat results/image)
owner="$(id -u):$(id -g)"
stage=dependencies
docker run --rm --user "$owner" -e HOME=/tmp --entrypoint php -v "$work/app:/work/app" \
  -v "$work/composer.phar:/work/composer.phar:ro" -w /work/app "$image" \
  /work/composer.phar install --no-plugins --no-scripts --no-interaction --prefer-dist
stage=diagnostic
docker run --rm --user "$owner" --network none --read-only --cap-drop ALL --security-opt no-new-privileges \
  --pids-limit 256 --tmpfs /tmp:rw,nosuid,nodev,size=256m -v "$work/app:/work/app:ro" \
  -v "$work/results:/work/results" -w /work/app "$image" -B benchmarks/transport-cost/cpu/cpu.py run /work/results
stage=verification
python3 -B "$source_dir/cpu.py" check "$work/results"
stage=completed
