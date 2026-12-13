"""Exploratory loopback cost diagnostic. Never a compiler or acceptance result."""
import argparse
import hashlib
import itertools
import json
import math
import os
from pathlib import Path
import platform
import re
import selectors
import statistics
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
APP = ROOT / 'benchmarks/application.php'
HTTP = ROOT / 'tools/confirmation/originals/http.php'
APP_SHA = '64191b402fea03884339b7adc457bbe321b1f942410c5d9601fa31fd21b377ef'
HTTP_SHA = 'f650bc0e1b750b950eeeed2d6126291739d3247b8ccd9dedf12a03803d1d094d'
WORKLOAD_SHA = '337ee63a3c10456de4e65dfc8856155f2bd8c617296c2073a62227131d99d366'
FLAGS = {'opcache.enable_cli': '1', 'opcache.file_update_protection': '0',
         'opcache.jit': 'tracing', 'opcache.jit_buffer_size': '64M'}
PHP = ['php', *(x for k, v in FLAGS.items() for x in ('-d', f'{k}={v}'))]
ARMS = ('native', 'transport', 'envelope')
KIND = 'TRANSPORT-COST-DIAGNOSTIC-ONLY'
NORMALIZED = b'{"name":"Example","counts":[1,2,3],"graph":4,"scope":0,"hops":3,"job":2,"event":[2]}'
CLIENT = r"""<?php
declare(strict_types=1);
$url = 'http://'.$argv[1].'/bench';
$warm = loadHttp($url, 256, 8);
$timed = loadHttp($url, (int) $argv[2], 8);
echo json_encode(['warmup' => $warm, 'sample' => $timed], JSON_THROW_ON_ERROR);
"""
# The original worker has already processed 1 cold and 1,024 warm native cycles.
# Rebuilding each body preserves byte lengths and scope progression without a cache.
CHECK_INPUT = r"""            if ($body !== '{"name":" Example ","items":[{"count":1},{"count":2},{"count":3}]}'
                || $headers['accept'] !== 'application/json' || $headers['content-type'] !== 'application/json') {
                throw new RuntimeException('Unexpected diagnostic POST');
            }
            ++$sequence;
"""
TRANSPORT = r"""            $body = json_encode(['name' => 'Example', 'counts' => [1, 2, 3], 'graph' => 4,
                'scope' => $sequence, 'hops' => 3, 'job' => $sequence + 2, 'event' => [$sequence + 2]],
                JSON_THROW_ON_ERROR);
            $response = new class {
                public function getStatusCode(): int { return 200; }
            };
"""
ENVELOPE = r"""            $input = $request->json()->all();
            $response = new \Illuminate\Http\JsonResponse(['name' => trim($input['name']),
                'counts' => array_column($input['items'], 'count'), 'graph' => 4, 'scope' => $sequence,
                'hops' => 3, 'job' => $sequence + 2, 'event' => [$sequence + 2]]);
            $body = $response->getContent();
"""


def require(ok, reason):
    if not ok:
        raise ValueError(reason)


def sha(data):
    return hashlib.sha256(data).hexdigest()


def sources(http):
    require(sha(http) == HTTP_SHA, 'Original HTTP harness drift')
    source = http.decode()
    server = source.split("<<<'SERVER'\n", 1)[1].split('\nSERVER;', 1)[0]
    client = CLIENT + source[source.index('function loadHttp('):]
    create = server.index('            $request = ')
    handle = server.index('            $response = $kernel->handle')
    wire = server.index('            $wire = ')
    return client, {
        'native': server,
        'transport': server[:create] + CHECK_INPUT + TRANSPORT + server[wire:],
        'envelope': server[:create] + CHECK_INPUT + server[create:handle] + ENVELOPE + server[wire:],
    }


def schedule(smoke):
    blocks = [ARMS] if smoke else itertools.permutations(ARMS)
    for block, order in enumerate(blocks):
        for position, arm in enumerate(order):
            yield block, position, arm


def validate(row, key, smoke, client, servers):
    block, position, arm = key
    require(row['kind'] == KIND and row['smoke'] is smoke, 'Ineligible record')
    require((row['block'], row['position'], row['arm']) == key, 'Sample order')
    require(row['server_sha256'] == sha(servers[arm].encode())
            and row['client_sha256'] == sha(client.encode()), 'Transport source')
    state = row['state']
    require(state['runtime_flags'] == FLAGS and state['opcache'] is True and state['jit'] is True
            and state['internal_warmup_requests'] == 1024, 'Worker settings')
    for name, count in [('warmup', 256), ('sample', 16 if smoke else 20000)]:
        record = row[name]
        require(record['requests'] == count and record['response_hash'] == sha(NORMALIZED * count),
                'Response count or canonical response digest')
        require(record['client_diagnostics'] is None and record['server_diagnostics'] == [],
                'Instrumented client')
        elapsed = record['elapsed_ms']
        require(math.isfinite(elapsed) and elapsed > 0
                and math.isclose(record['throughput'], count * 1000 / elapsed, rel_tol=1e-12),
                'Elapsed time or throughput')
        require(0 < record['p50_us'] <= record['p95_us'] <= record['p99_us'], 'Latency order')


def replay(path):
    client, servers = sources(HTTP.read_bytes())
    rows = [json.loads(line) for line in path.read_bytes().splitlines()]
    require(bool(rows), 'Missing records')
    smoke = rows[0]['smoke']
    require(type(smoke) is bool and len(rows) == (3 if smoke else 18), 'Incomplete diagnostic')
    for row, key in zip(rows, schedule(smoke)):
        validate(row, key, smoke, client, servers)
        for name in ('state', 'machine', 'system'):
            require(row[name] == rows[0][name], 'Runtime drift')
    if smoke:
        return {'kind': KIND, 'smoke': True, 'checked_http_responses': 3 * (256 + 16)}
    costs = {arm: statistics.median(1e6 / r['sample']['throughput'] for r in rows if r['arm'] == arm)
             for arm in ARMS}
    return {'kind': KIND, 'smoke': False, 'checked_http_responses': 18 * (256 + 20000),
            'median_wall_us_per_completed_request': costs,
            'hypothetical_native_divided_by_25_us': costs['native'] / 25}


def run_worker(root, key, smoke, client, servers, log):
    block, position, arm = key
    args = [*PHP, root / f'{arm}.php', 'native', 'measure', 'constructors', 'graphs', 'cached']
    with subprocess.Popen(args, stdout=subprocess.PIPE, stderr=log, stdin=subprocess.DEVNULL) as worker:
        try:
            with selectors.DefaultSelector() as selector:
                selector.register(worker.stdout, selectors.EVENT_READ)
                require(selector.select(60), 'Startup timeout')
            state = json.loads(worker.stdout.readline(8192))
            address = state.pop('address')
            require(re.fullmatch(r'127\.0\.0\.1:[1-9]\d{0,4}', address), 'Unexpected listener')
            result = subprocess.run([*PHP, root / 'client.php', address, '16' if smoke else '20000'],
                                    stdout=subprocess.PIPE, stderr=log, check=True, timeout=180)
            require(worker.poll() is None, 'Server exited prematurely')
        finally:
            if worker.poll() is None:
                worker.terminate()
                try:
                    worker.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    worker.kill()
                    raise
    require(log.tell() == 0, 'Unexpected PHP stderr')
    return {'kind': KIND, 'smoke': smoke, 'block': block, 'position': position, 'arm': arm,
            'state': state, 'system': platform.system(), 'machine': platform.machine(),
            'client_sha256': sha(client.encode()), 'server_sha256': sha(servers[arm].encode()),
            **json.loads(result.stdout)}


def run(output, smoke, witness=None):
    output = output.resolve()
    require(not output.is_relative_to(ROOT), 'Use an external output directory')
    output.mkdir(mode=0o700, exist_ok=False)
    path = output / 'rows.jsonl'
    client, servers = sources(HTTP.read_bytes())
    require(sha(APP.read_bytes()) == APP_SHA, 'Application exporter drift')
    with tempfile.TemporaryDirectory(prefix='elide-transport-') as tmp:
        made = subprocess.run([*PHP, APP, '--cached-graphs', '--export-fixture'],
                              env=dict(os.environ, TMPDIR=tmp), capture_output=True, timeout=180)
        (output / 'export.err').write_bytes(made.stderr)
        made.check_returncode()
        root = Path(made.stdout.decode().strip()).resolve()
        require(not made.stderr and root.parent == Path(tmp).resolve()
                and re.fullmatch('elide-application-benchmark-[a-f0-9]{12}', root.name), 'Fixture export')
        require(sha((root / 'app/Workload.php').read_bytes()) == WORKLOAD_SHA, 'Synthetic source')
        run_php = (root / 'run.php').read_text()
        require(run_php.count('$samples = [];') == 1, 'Unexpected bootstrap')
        prefix = run_php.split('$samples = [];')[0]
        (root / 'client.php').write_text(client)
        for arm, server in servers.items():
            (root / f'{arm}.php').write_text(prefix + server)
        if witness:
            witness(root, 'before')
        with path.open('x') as stream:
            for key in schedule(smoke):
                with (output / f'{key[0]}-{key[2]}.err').open('xb') as log:
                    row = run_worker(root, key, smoke, client, servers, log)
                print(json.dumps(row, separators=(',', ':')), file=stream, flush=True)
                validate(row, key, smoke, client, servers)
        if witness:
            witness(root, 'after')
    return replay(path)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    options = parser.add_mutually_exclusive_group(required=True)
    for switch in ('smoke', 'measure', 'replay'):
        options.add_argument('--' + switch, type=Path)
    args = parser.parse_args()
    summary = replay(args.replay) if args.replay else run(args.smoke or args.measure, bool(args.smoke))
    print(json.dumps(summary, indent=2))
