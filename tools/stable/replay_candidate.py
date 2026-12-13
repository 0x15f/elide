"""Replay the retained format 97 rehearsal. This command cannot publish a release."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

from run import HERE, ROOT, digest, inventory, require
from verify import PUBLISHED

BASE = '0a7cbc8cb3a50ee45583b406433e9c68d504712f'
PREVIEW = '17e105212a4ebbfcbc61d7b527e051ab79809270'
AUDIT = '784e294838bea7f15553afd22a11aee6eaf98701677e49eaa30129e7c9f35211'
UPGRADE = ROOT / 'tools/upgrade-rehearsal/candidates'
OCTANE = ROOT / 'benchmarks/octane'


def check_audit(source):
    path = HERE / 'results/rehearsal-17e1052.json'
    require(digest(path) == AUDIT, 'Reviewed CI summary changed')
    audit = json.loads(path.read_bytes())
    require((audit['parent'], audit['commit'], audit['format'], audit['compiler_version']) ==
            (BASE, PREVIEW, 97, '1.0.0-rc.1'), 'Rehearsal identity changed')
    files = inventory(source)
    encoding = json.dumps(files, sort_keys=True, separators=(',', ':')).encode()
    require(hashlib.sha256(encoding).hexdigest() == audit['production_sha256'], 'Preview sources changed')
    require(set(audit['runs']) == {'tests', 'installed', 'upstream'}, 'Missing CI producer')
    for job in audit['runs'].values():
        require(job['attempt'] == 1 and job['conclusion'] == 'success' and
                digest(source / job['workflow']) == job['workflow_sha256'], 'CI workflow drift')


def run(*args, **env):
    subprocess.run([sys.executable, '-B', *args], cwd=ROOT, check=True, env={**os.environ, **env})


def scenarios(source, commit, directory):
    records = sorted((HERE / 'results' / directory).glob('*/manifest.json'))
    require(len(records) == len(PUBLISHED[commit]) and
            {digest(p) for p in records} == set(PUBLISHED[commit].values()), 'Unexpected scenario manifests')
    run(source / 'tools/stable/verify.py', '--matrix', '--commit', commit, *(p.parent for p in records))


def replay():
    os.environ['GIT_NO_REPLACE_OBJECTS'] = '1'
    run('tools/installed-integration/validate_current_proof.py')
    run('compatibility/options/validate.py')
    current = json.loads((ROOT / 'compatibility/options/stability.json').read_bytes())['release_scenarios']
    directory = Path(current['manifests'][0]['path']).parent.parent.name
    scenarios(ROOT, current['commit'], directory)
    with tempfile.TemporaryDirectory(prefix='elide-replay-') as work:
        source = Path(work) / 'candidate'
        run(UPGRADE / 'candidate.py', PREVIEW, source, 'prepare')
        check_audit(source)
        scenarios(source, PREVIEW, 'ci49079340695')
        run('-m', 'unittest', 'discover', '-s', UPGRADE, PREVIEW_SHA=PREVIEW,
            ELIDE_REHEARSAL_SOURCE=str(source))
    for ext in ('swoole', 'openswoole'):
        run(OCTANE / 'defaults/rehearse.py', 'verify', OCTANE / 'defaults' / 'ci49079511613' / ext,
            OCTANE_EXTENSION=ext)
        run(OCTANE / 'lifecycle.py', 'verify',
            ROOT / 'docs/experiments/results' / f'octane-lifecycle-{ext}-17e1052', OCTANE_EXTENSION=ext)
    print('Replayed format 97 release evidence. No live HTTP runs or release publication.')


if __name__ == '__main__':
    replay()
