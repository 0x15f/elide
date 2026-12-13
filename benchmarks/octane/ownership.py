"""Optional, post-measurement ownership records. No timing or analyzer dependency."""
import hashlib
import http.client
import json
from pathlib import Path
import re

SDK = 'vendor/laravel/framework/src/Illuminate/'
CONCERNS = SDK + 'Database/Eloquent/Concerns/'
OVERLAY = '.elide/framework/'
ATTRIBUTES = CONCERNS + 'HasAttributes.php'
GENERATED_ATTRIBUTES = OVERLAY + 'HasAttributes.php'
# A generated trait on a native Model is distinct from the Article::getAttribute override.
SOURCES = {
    'attribute': {
        'native': ('model', ATTRIBUTES),
        'trait': ('model', GENERATED_ATTRIBUTES),
        'compiled': ('article', '.elide/source/app/Models.php'),
    },
    'array': {'native': ('arr', SDK + 'Collections/Arr.php'), 'compiled': ('arr', OVERLAY + 'Arr.php')},
    'string': {'native': ('str', SDK + 'Support/Str.php'), 'compiled': ('str', OVERLAY + 'Str.php')},
    'casts': {'native': ('model', ATTRIBUTES), 'compiled': ('model', GENERATED_ATTRIBUTES)},
    'recursion': {
        'native': ('model', CONCERNS + 'PreventsCircularRecursion.php'),
        'compiled': ('model', OVERLAY + 'PreventsCircularRecursion.php'),
    },
}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def verify(report, arm, app, generation, pid):
    if (not isinstance(report, dict) or set(report) != {'pid', 'generation', 'count', 'methods'}
            or type(report['pid']) is not int or report['pid'] != pid
            or report['generation'] != generation or not re.fullmatch(rf'{pid}-[0-9a-f]{{12}}', generation)
            or type(report['count']) is not int or report['count'] != 5256):
        raise ValueError('Worker identity or request count changed')
    rows = report['methods']
    if not isinstance(rows, dict) or rows.keys() != SOURCES.keys() or arm not in ('elide', 'rawdog'):
        raise ValueError('Unexpected probe targets')
    artifacts = json.loads((app / '.elide/manifest.json').read_text())['artifacts'] if arm == 'elide' else {}
    result = {}
    for name, choices in SOURCES.items():
        row = rows[name]
        if not isinstance(row, dict) or set(row) != {'owner', 'location', 'sha256'}:
            raise ValueError('Unexpected method metadata')
        for kind, (owner, path) in choices.items():
            if row['owner'] != owner or row['location'] != digest(path.encode()):
                continue
            if kind != 'native' and (arm != 'elide' or artifacts.get(path.removeprefix('.elide/')) != row['sha256']):
                raise ValueError('Unexpected generated source')
            if digest((app / path).read_bytes()) != row['sha256']:
                raise ValueError('Loaded source digest mismatch')
            result[name] = kind
            break
        else:
            raise ValueError('Unknown method owner or location')
    return result


def inspect_worker(arm, directory, port, generation, pid):
    connection = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
    try:
        connection.request('GET', '/bench/health', headers={'Accept': 'application/json', 'X-Bench-Ownership': '1'})
        response = connection.getresponse()
        body = response.read()
        if response.status != 200:
            raise RuntimeError(f'Ownership check returned HTTP {response.status}')
        report = json.loads(body)
        result = verify(report, arm, Path('/work/apps') / arm, generation, pid)
        with (directory / 'ownership.json').open('x') as stream:
            json.dump({'worker': report, 'verified_sources': result}, stream, indent=2)
    finally:
        connection.close()
