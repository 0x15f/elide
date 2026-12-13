"""Bind the standalone Linux diagnostic to the actual client and complete workers."""
import argparse
import json
from pathlib import Path
import platform
import re
import subprocess

import diagnose as d

REVISION = '3eb78bb6d0137dceaca165ffe070c0244fbf45bc'
LOCK = '65c15211a471d3eea56882d3f72739194a2848d845f32d9e74a9008f363e31e7'
DOCKERFILE = '45a21dc6fdb7305c2b2b45dc0f5e9f3d47fb67e08d6f4f6c166e972b7126ec10'
PREFIX = '1bd4b050c8127fade6bd7034a4ea122056dd27d9c78d28f1f058a0ccd45f850f'
PROBE = r"""
$status = opcache_get_status(false);
$settings = ['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'];
echo json_encode([
    'php' => PHP_VERSION, 'zts' => (bool) PHP_ZTS, 'os' => PHP_OS_FAMILY, 'arch' => php_uname('m'),
    'opcache' => $status['opcache_enabled'], 'jit' => $status['jit']['on'],
    'runtime_flags' => array_combine($settings, array_map(ini_get(...), $settings)),
    'binary_sha256' => hash_file('sha256', PHP_BINARY), 'curl' => curl_version()['version'],
    'curl_ssl' => curl_version()['ssl_version']
], JSON_THROW_ON_ERROR);
"""


def digest(path):
    return d.sha(path.read_bytes())


def expected():
    app = d.APP.read_bytes()
    d.require(d.sha(app) == d.APP_SHA, 'Exporter drift')
    # Unmodified cached-graphs export of 3eb78bb on the pinned SDK.
    body = app[app.index(b"$start = hrtime(true);"):].split(b"$samples = [];")[0]
    prefix = ('<?php const ELIDE_BENCHMARK_VALIDATION_EXPECTED = true;\n'
              'const ELIDE_BENCHMARK_VALIDATION_RESULTS_EXPECTED = true;\n'
              + body.decode())
    d.require(d.sha(prefix.encode()) == PREFIX, 'Native bootstrap drift')
    client, servers = d.sources(d.HTTP.read_bytes())
    return {'client.php': client, **{k + '.php': prefix + v for k, v in servers.items()}}


def sources():
    files = {name: d.sha(data.encode()) for name, data in expected().items()}
    return {'prefix_sha256': PREFIX, 'application_sha256': d.APP_SHA,
            'http_sha256': d.HTTP_SHA, 'workload_sha256': d.WORKLOAD_SHA,
            'composer_lock_sha256': LOCK, 'dockerfile_sha256': DOCKERFILE,
            'diagnose_sha256': digest(d.HERE / 'diagnose.py'), 'files': files}


def validate(metadata):
    d.require(metadata['kind'] == d.KIND and metadata['fixture_revision'] == REVISION, 'Source revision')
    d.require(metadata['sources'] == sources(), 'Worker or client mismatch')
    d.require(metadata['command'] == d.PHP and metadata['server_options'] ==
              ['native', 'measure', 'constructors', 'graphs', 'cached'], 'Runtime command')
    env = metadata['runtime']
    d.require(env['php'] == '8.5.13' and env['zts'] is False and env['runtime_flags'] == d.FLAGS
              and env['opcache'] is True and env['jit'] is True
              and env['os'] == 'Linux' and env['arch'] == 'x86_64', 'Runtime mismatch')
    d.require(re.fullmatch('[0-9a-f]{64}', env['binary_sha256']) and env['curl'] and env['curl_ssl'],
              'Runtime detail missing')


def capture(root):
    for filename, expected_text in expected().items():
        d.require((root / filename).read_bytes() == expected_text.encode(), 'File mismatch ' + filename)
    d.require(digest(d.ROOT / 'composer.lock') == LOCK, 'SDK lock mismatch')
    runtime = json.loads(subprocess.check_output([*d.PHP, '-r', PROBE]))
    metadata = {'kind': d.KIND, 'fixture_revision': REVISION, 'sources': sources(),
                'command': d.PHP, 'server_options': ['native', 'measure', 'constructors', 'graphs', 'cached'],
                'runtime': runtime}
    validate(metadata)
    return metadata


def verify(folder):
    for phase in ('before', 'after'):
        raw = (folder / f'{phase}.json').read_bytes()
        validate(json.loads(raw))
    d.require(raw == (folder / 'before.json').read_bytes(), 'Environment changed')
    path = folder / 'run/rows.jsonl'
    report = d.replay(path)
    d.require(not report['smoke'], 'Smoke samples in full run')
    for row in map(json.loads, path.read_bytes().splitlines()):
        d.require(row['state']['php'] == '8.5.13' and row['state']['laravel'] == 'v13.46.0'
                  and row['system'] == 'Linux' and row['machine'] == 'x86_64', 'Worker runtime')
    d.require(report == json.loads((folder / 'summary.json').read_bytes()), 'Summary disagreement')
    return report


def measure(folder):
    d.require(platform.system() == 'Linux' and platform.machine() == 'x86_64', 'Linux x64 required')

    def record(root, phase):
        with (folder / f'{phase}.json').open('x') as file:
            print(json.dumps(capture(root), indent=2), file=file)

    report = d.run(folder / 'run', False, witness=record)
    with (folder / 'summary.json').open('x') as file:
        print(json.dumps(report, indent=2), file=file)
    return verify(folder)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=('run', 'verify'))
    parser.add_argument('folder', type=Path)
    args = parser.parse_args()
    print(json.dumps((measure if args.action == 'run' else verify)(args.folder), indent=2))
