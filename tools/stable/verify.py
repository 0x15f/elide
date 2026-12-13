"""Verify installed evidence, identities and each scenario's independent oracle."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import runpy

from run import HERE, ROOT, SCENARIOS, inventory, require

PAIRS = {
    ('8.5', '12.77.0'): ('v12.12.2', '13b943329224ce9908dc72fadf34c1d4f90c07b9'),
    ('8.5', '13.46.0'): ('v13.11.0', '7129f8a374a0fa604800440050edb827a3d9113e'),
    ('8.6', '13.46.0'): ('v13.11.0', '7129f8a374a0fa604800440050edb827a3d9113e'),
}


def identity(record, commit):
    require(record['schema'] == 1 and record['status'] == 'pass', 'Incomplete gate')
    require(re.fullmatch('[0-9a-f]{40}', commit) and record['commit'] == commit, 'Wrong commit')
    require(record['production_files'] == inventory(ROOT), 'Production tree changed')
    pair = record['runtime']['php'], record['runtime']['framework']
    require(pair in PAIRS and (record['scaffold'], record['framework_ref']) == PAIRS[pair],
            'Unexpected Laravel version or source')
    require(record['php'].startswith(pair[0] + '.'), 'PHP version drift')
    for field in ('archive_sha256', 'lock_sha256'):
        require(re.fullmatch('[a-f0-9]{64}', record[field]), 'Bad source identity')
    require(set(record['scenarios']) == set(SCENARIOS), 'Missing or unknown scenario')
    return pair


def verify(folder, commit):
    expected = {'manifest.json'} | {name + '.json' for name in SCENARIOS}
    require({f.name for f in folder.iterdir()} == expected
            and all(f.is_file() and not f.is_symlink() for f in folder.iterdir()), 'Unexpected proof files')
    record = json.loads((folder / 'manifest.json').read_bytes())
    pair = identity(record, commit)
    for name in SCENARIOS:
        raw = (folder / (name + '.json')).read_bytes()
        require(record['scenarios'][name] == {'status': 'pass', 'sha256': hashlib.sha256(raw).hexdigest()},
                'Scenario evidence changed')
        report = json.loads(raw)
        require(report['status'] == 'pass', 'Incomplete scenario')
        version = report
        if name in ('transactions', 'web'):
            version = report['arms']['native']
        if name == 'queue':
            version = report['arms']['native']['producer']
        require((version['php'], version['laravel']) == (record['php'], pair[1]),
                'Worker runtime differs from installed baseline')
        runpy.run_path(str(HERE / name / 'run.py'))['verify'](report)
    return pair


def matrix(folders, commit):
    pairs = [verify(folder, commit) for folder in folders]
    require(len(pairs) == len(PAIRS) and set(pairs) == set(PAIRS), 'Incomplete or duplicate runtime matrix')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--commit', required=True)
    parser.add_argument('--matrix', action='store_true')
    parser.add_argument('folders', type=Path, nargs='+')
    args = parser.parse_args()
    if args.matrix:
        matrix(args.folders, args.commit)
    else:
        for folder in args.folders:
            print(verify(folder, args.commit))
    print('Verified installed scenario evidence')
