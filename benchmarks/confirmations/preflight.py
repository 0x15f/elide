"""Check the committed source freeze locally before dispatching a Linux confirmation."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
WORKFLOW = '.github/workflows/synthetic-confirmation-linux.yml'
FROZEN = ('src', 'bin', 'benchmarks', 'composer.json')


def git(*args):
    return subprocess.check_output(['git', '--no-replace-objects', *args], cwd=ROOT)


def preflight(commit):
    if not re.fullmatch('[a-f0-9]{40}', commit):
        raise ValueError('Supply the full preregistration commit SHA')

    def blob(path):
        return git('cat-file', 'blob', f'{commit}:{path}')

    manifest = json.loads(blob('tools/confirmation/source-manifest.json'))
    candidate = manifest['candidate_pin']
    if not re.fullmatch('[a-f0-9]{40}', candidate):
        raise ValueError('Invalid candidate pin')
    changed = git('diff', '--no-renames', '--name-only', candidate, commit, '--', *FROZEN)
    if changed:
        raise ValueError('Frozen files changed after candidate selection\n' + changed.decode())
    for name, expected in manifest['files'].items():
        if hashlib.sha256(blob(name)).hexdigest() != expected:
            raise ValueError(f'Unexpected source digest for {name}')
    plans = set(re.findall(r'tools/confirmation/plans/linux-formal-v[0-9]+\.json',
                           blob(WORKFLOW).decode()))
    if len(plans) != 1 or not (plans | {WORKFLOW}) <= manifest['files'].keys():
        raise ValueError('Cannot identify one pinned formal plan and workflow')
    plan = json.loads(blob(plans.pop()))
    if plan['candidate_commit'] != candidate or plan['status'] != 'PREREGISTERED':
        raise ValueError('Plan does not match candidate')
    return {'candidate_commit': candidate, 'preregistration_commit': commit,
            'experiment_id': plan['experiment_id']}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preregistration')
    try:
        print(json.dumps(preflight(parser.parse_args().preregistration), indent=2))
    except (ValueError, KeyError, subprocess.CalledProcessError) as error:
        sys.exit(str(error))
