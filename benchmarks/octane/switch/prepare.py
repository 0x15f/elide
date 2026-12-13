"""Prepare two physical release roots and check their compiled identities."""

import json
from pathlib import Path
import sys
from zipfile import ZipFile

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from fixture import prepare as fixture

RELEASES = ('A', 'B')
OVERLAYS = ('Workload.php', 'SwitchController.php', 'LateMarker.php')
REPORT = Path('releases.json')


def sources(release):
    bootstrap = (fixture.FIXTURE / 'bootstrap.php').read_text()
    marker = "    Route::get('/bench/health', HealthController::class);"
    if bootstrap.count(marker) != 1:
        raise ValueError('Unexpected fixture routing')
    route = r"    Route::get('/bench/switch/{phase}', \Bench\SwitchController::class);"
    return {
        'bootstrap/app.php': bootstrap.replace(marker, marker + '\n' + route),
        'config/release.php': f"<?php return ['id' => '{release}'];\n",
        'app/Workload.php': (fixture.FIXTURE / 'Workload.php').read_text(),
        **{'app/' + name: (HERE / name).read_text().replace('@RELEASE@', release)
           for name in ('SwitchController.php', 'LateMarker.php')},
    }


def create(commit):
    package = fixture.candidate(commit)
    for release in RELEASES:
        fixture.create(release, package)
        for path, content in sources(release).items():
            (fixture.APPS / release / path).write_text(content)
    # Reuse the native extension/table probe without creating a baseline app.
    probe = (fixture.FIXTURE / 'check-extension.php').read_text()
    if probe.count('apps/rawdog/') != 1:
        raise ValueError('Unexpected extension probe layout')
    Path('check-extension.php').write_text(probe.replace('apps/rawdog/', 'apps/A/'))


def hashes(release, commit):
    root = fixture.APPS / release
    if root.resolve() != root:
        raise ValueError('Expected a physical release directory')
    expected = sources(release)
    for name, content in expected.items():
        if (root / name).read_text() != content:
            raise ValueError(f'Unexpected release source {release}/{name}')
    packages = {p['name']: p for p in fixture.lock(release)}
    if (packages['0x15f/elide']['dist']['reference'] != commit
            or packages['laravel/octane']['dist']['reference'] != '13cf8263b594cd1dbb638c4d4773e83430fe7dd8'
            or '0x15f/rawdog' in packages):
        raise ValueError('Unexpected locked dependencies')
    with ZipFile(fixture.ARCHIVE) as archive:
        for name in archive.namelist():
            if name.startswith(('src/', 'bin/')) and not name.endswith('/'):
                if (root / 'vendor/0x15f/elide' / name).read_bytes() != archive.read(name):
                    raise ValueError(f'Installed candidate differs at {name}')
    paths = [*expected, 'composer.lock', 'bootstrap/cache/config.php', '.elide/manifest.json']
    artifacts = json.loads((root / '.elide/manifest.json').read_bytes())['artifacts']
    for name in OVERLAYS:
        relative = 'source/app/' + name
        if fixture.digest(root / '.elide' / relative) != artifacts[relative]:
            raise ValueError(f'Overlay hash mismatch for {release}/{name}')
        paths.append('.elide/' + relative)
    return {path: fixture.digest(root / path) for path in paths}


def report(commit):
    fixture.candidate(commit)
    releases = {release: hashes(release, commit) for release in RELEASES}
    for path, value in releases['A'].items():
        shared = path in ('composer.lock', 'bootstrap/app.php', 'app/Workload.php', '.elide/source/app/Workload.php')
        if (value == releases['B'][path]) != shared:
            raise ValueError(f'Unexpected release parity for {path}')
    return {'candidate_commit': commit, 'archive_sha256': fixture.digest(fixture.ARCHIVE), 'releases': releases}


if __name__ == '__main__':
    command, commit = sys.argv[1:]
    if command == 'create':
        create(commit)
    elif command == 'record':
        fixture.dump(REPORT, report(commit))
    elif command == 'check':
        if json.loads(REPORT.read_bytes()) != report(commit):
            raise ValueError('Release identities changed after verification')
    else:
        raise ValueError('Expected create, record or check')
