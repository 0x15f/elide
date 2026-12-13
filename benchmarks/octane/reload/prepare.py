"""Install the existing switch barrier and lifecycle routes in both cached applications."""

import os
from pathlib import Path
import sys

from fixture import prepare as fixture
from switch.prepare import sources

RELEASE = 'fixed'


def additions():
    extra = sources(RELEASE)
    route = r"    Route::get('/bench/lifecycle/{phase}', \Bench\LifecycleController::class);"
    bootstrap = extra['bootstrap/app.php']
    marker = "    Route::get('/bench/health', HealthController::class);"
    if bootstrap.count(marker) != 1:
        raise ValueError('Unexpected health route')
    extra['bootstrap/app.php'] = bootstrap.replace(marker, marker + '\n' + route)
    return extra


def create(arm, package):
    if os.environ.get('OCTANE_LIFECYCLE') != 'true':
        raise ValueError('Lifecycle fixture required')
    fixture.create(arm, package)
    root = fixture.APPS / arm
    for relative, source in additions().items():
        (root / relative).write_text(source)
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
        raise ValueError('Unexpected setup command')
