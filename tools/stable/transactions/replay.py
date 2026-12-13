"""Verify one retained summary and reject mutated positive and negative controls."""
import argparse
from copy import deepcopy
import json
from pathlib import Path

from run import HERE, digest, require, verify


def controls(report):
    def mutate(name, edit):
        candidate = deepcopy(report)
        edit(candidate)
        try:
            verify(candidate)
        except ValueError:
            return
        raise ValueError('Accepted mutation: ' + name)

    def both(edit):
        def apply(candidate):
            for arm in candidate['arms'].values():
                edit(arm['behavior'])
        return apply

    def expose_write(behavior):
        behavior['trace'][0][4] = True

    def swap_versions(candidate):
        for arm in candidate['arms'].values():
            arm['laravel'] = '12.77.0' if arm['laravel'] == '13.46.0' else '13.46.0'

    mutate('same missing callback in both arms', both(lambda b: b['trace'].pop(3)))
    mutate('uncommitted write visible in both arms', both(expose_write))
    mutate('same extra durable row in both arms', both(lambda b: b['observer'].append('rollback')))
    mutate('wrong callback order', both(lambda b: b['trace'].reverse()))
    mutate('wrong nested rollback policy', swap_versions)
    mutate('production guard off', lambda r: r['arms']['production'].update(object_event_guard=False))
    mutate('production source substituted', lambda r: r['arms']['production'].update(
        owners=r['arms']['native']['owners']))
    mutate('artifact hash changed', lambda r: r['preparation']['artifacts'].update({'Application.php': '0' * 64}))
    mutate('runtime drift', lambda r: r['arms']['production'].update(sqlite='invalid'))


def replay(summary):
    report = json.loads(summary.read_bytes())
    require(report['schema'] == 1 and report['status'] == 'pass', 'Incomplete transaction proof')
    require(report['fixture_sha256'] == digest(HERE / 'Fixture.php.stub'), 'Fixture changed')
    verify(report)
    controls(report)
    arm = report['arms']['production']
    print('PASS', arm['php'], arm['laravel'], len(arm['behavior']['trace']), 'records per arm, 9 mutations rejected')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('summary', type=Path)
    replay(parser.parse_args().summary)
