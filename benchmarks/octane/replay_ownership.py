"""Replay completed ownership-enabled experiments using the public records."""
import argparse
import json
import math
from pathlib import Path
import re

from analyze import analyze, schedule
from ownership import SOURCES, digest


def check(condition, message):
    if not condition:
        raise ValueError(message)


def read(path):
    return json.loads(path.read_bytes())


def replay(bundle):
    root = bundle / 'results'
    summary = analyze(root)
    recorded = read(root / 'summary.json')
    check(recorded.keys() == summary.keys(), 'Unexpected summary fields')
    for key, expected in summary.items():
        actual = recorded[key]
        # CPython and platform math libraries can differ in the final bit.
        if type(expected) is float:
            check(type(actual) is float and math.isclose(actual, expected, rel_tol=1e-12), key)
        else:
            check(expected == actual, key)

    parity = read(bundle / 'dependency-parity.json')
    commit = (root / 'commit').read_text().strip()
    check(re.fullmatch('[0-9a-f]{40}', commit) and parity['candidate_commit'] == commit, 'Source')
    check(parity['status'] == 'EXACT-SHARED-DEPENDENCY-PARITY' and
          parity['workload_sha256'] == summary['workload_sha256']['rawdog'], 'Baseline')
    check((root / 'archive.sha256').read_text().split()[0] == parity['archive_sha256'], 'Archive')
    packages = {}
    for arm in ('rawdog', 'elide'):
        lock = bundle / 'apps' / arm / 'composer.lock'
        check(digest(lock.read_bytes()) == parity['locks'][arm], 'Lock digest')
        packages[arm] = {row['name']: row for row in read(lock)['packages']}
    common = packages['rawdog'].keys() & packages['elide'].keys()
    for arm, items in packages.items():
        check(sorted(items.keys() - common) == parity['arm_specific'][arm], 'Arm-specific dependencies')
    check(len(common) == parity['common_packages'], 'Dependency count')
    for package in common:
        for key in ('version', 'source', 'dist'):
            check(packages['rawdog'][package].get(key) == packages['elide'][package].get(key), package)
    check(packages['elide']['0x15f/elide']['dist']['reference'] == commit, 'Candidate identity')
    check(packages['rawdog']['0x15f/rawdog']['dist']['reference'] ==
          '610797b932b207f5347c78c2f6b03ebb03682345', 'Helper identity')

    inventories = {}
    for pair, arm in schedule():
        folder = root / f'{pair:02}-{arm}'
        report = read(folder / 'ownership.json')
        worker = report['worker']
        check(worker['pid'] == read(folder / 'health.json')['pid']
              and worker['generation'] == read(folder / 'result.json')['generation']
              and worker['count'] == 5256, 'Wrong worker or count')
        check(worker['methods'].keys() == report['verified_sources'].keys() == SOURCES.keys(),
              'Unexpected targets')
        for name, row in worker['methods'].items():
            kind = report['verified_sources'][name]
            check(kind in SOURCES[name] and (arm == 'elide' or kind == 'native'), 'Invalid origin')
            owner, location = SOURCES[name][kind]
            check(row['owner'] == owner and row['location'] == digest(location.encode())
                  and re.fullmatch('[0-9a-f]{64}', row['sha256']), name)
        check(inventories.setdefault(arm, worker['methods']) == worker['methods'], 'Source drift')
    return {arm: read(root / f'00-{arm}/ownership.json')['verified_sources'] for arm in inventories}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('bundle', type=Path)
    print(json.dumps(replay(parser.parse_args().bundle), indent=2))
