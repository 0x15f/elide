"""Specialize setup.sh's fixture creation for the untimed compatibility probe."""

import json
import sys

from fixture import prepare as fixture

HERE = fixture.FIXTURE.parent / 'bridge'


def create(arm, package):
    fixture.create(arm, package)
    root = fixture.APPS / arm
    bootstrap = root / 'bootstrap/app.php'
    text = bootstrap.read_text()
    marker = "    Route::get('/bench/health', HealthController::class);"
    if text.count(marker) != 1:
        raise ValueError('Unexpected fixture routes')
    route = r"    Route::get('/bench/bridge/{phase}', \Bench\BridgeController::class);"
    bootstrap.write_text(text.replace(marker, marker + '\n' + route))
    (root / 'app/BridgeController.php').write_bytes((HERE / 'BridgeController.php').read_bytes())

    if arm == 'elide':
        path = root / 'composer.json'
        manifest = json.loads(path.read_bytes())
        manifest['autoload']['files'] = ['bootstrap/rawdog.php']
        fixture.dump(path, manifest)
        (root / 'bootstrap/rawdog.php').write_bytes((HERE / 'rawdog.php').read_bytes())

    return {str(p.relative_to(root)): fixture.digest(p) for p in sorted(root.rglob('*')) if p.is_file()}


if __name__ == '__main__':
    command, commit = sys.argv[1:]
    if command == 'create':
        package = fixture.candidate(commit)
        fixture.dump(fixture.APPS / 'source-manifest.json', {arm: create(arm, package) for arm in fixture.ARMS})
    elif command == 'pin':
        fixture.pin()
    elif command == 'check':
        fixture.check(commit)
    else:
        raise ValueError('Expected create, pin or check')
