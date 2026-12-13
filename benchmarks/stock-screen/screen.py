"""Compare stock builds on loopback. No native Laravel arm or acceptance decision."""
import hashlib
import json
import math
from pathlib import Path
import statistics
import subprocess

ROOT = Path.cwd()
RESULTS = ROOT / 'results'
ORIGINAL = ROOT / 'originals'
PHP = ['php', '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0',
       '-d', 'opcache.jit=tracing', '-d', 'opcache.jit_buffer_size=64M']


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def prepare(arm):
    app = ROOT / arm
    command = PHP + [str(app / 'benchmarks/application.php'), '--cached-graphs', '--export-fixture']
    process = subprocess.run(command, capture_output=True)
    (RESULTS / f'{arm}.stderr').write_bytes(process.stderr)
    process.check_returncode()
    directory = Path(process.stdout.decode().strip()).resolve(strict=True)
    if process.stderr or not directory.name.startswith('elide-application-benchmark-'):
        raise RuntimeError('Unexpected export')
    worker = (directory / 'run.php').read_text()
    if (directory / 'app/Workload.php').read_bytes() != (ORIGINAL / 'Workload.php').read_bytes():
        raise RuntimeError('Workload changed')
    if worker.count('$samples = [];') != 1:
        raise RuntimeError('Unexpected worker boundary')
    stock = directory / '.elide-stock'
    manifest = json.loads((stock / 'manifest.json').read_bytes())
    for name, expected in manifest['artifacts'].items():
        if digest(stock / name) != expected:
            raise RuntimeError('Generated file changed')
    server = http.split("<<<'SERVER'\n", 1)[1].split('\nSERVER;', 1)[0]
    (directory / 'socket.php').write_text(worker.split('$samples = [];')[0] + server)
    record = dict(compiler_format=manifest['format'], artifacts=manifest['artifacts'],
                  workload=digest(directory / 'app/Workload.php'), socket=digest(directory / 'socket.php'),
                  lock=digest(app / 'composer.lock'))
    (RESULTS / f'{arm}.json').write_text(json.dumps(record, indent=2))
    return directory, record


http = (ORIGINAL / 'http.php').read_text()
roots, proofs = {}, {}
for arm in ['prior', 'candidate']:
    roots[arm], proofs[arm] = prepare(arm)
for key in ('socket', 'lock', 'workload'):
    if proofs['prior'][key] != proofs['candidate'][key]:
        raise RuntimeError('Nonidentical ' + key)
if proofs['prior']['artifacts'] == proofs['candidate']['artifacts']:
    raise RuntimeError('No generated change')

# Extract the unchanged concurrent client and checks, including the scope check.
client = ROOT / 'client.php'
client.write_text('<?php\ndeclare(strict_types=1);\n'
                  'echo json_encode(loadHttp($argv[1], (int)$argv[2], 8), JSON_THROW_ON_ERROR);\n'
                  + http[http.index('function loadHttp('):])
pairs = 20
measured = 20000
logs = []
for pair in range(pairs):
    times = {}
    for arm in (['prior', 'candidate'] if pair % 2 == 0 else ['candidate', 'prior']):
        out = RESULTS / f'{pair:02}-{arm}'
        out.mkdir()
        with (out / 'server.log').open('xb') as log:
            server = subprocess.Popen(PHP + [str(roots[arm] / 'socket.php'), 'stock', 'measure',
                                            'constructors', 'graphs', 'cached'],
                                      stdout=subprocess.PIPE, stderr=log)
            try:
                line = server.stdout.readline()
                (out / 'ready.json').write_bytes(line)
                state = json.loads(line)
                if not all(state[k] is True for k in ('opcache', 'jit', 'constructor_ready',
                                                       'validation_success_ready', 'validation_results_ready',
                                                       'method_ready', 'graph_ready')):
                    raise RuntimeError('Activation failure')
                if state['internal_warmup_requests'] != 1024 or not state['address'].startswith('127.0.0.1:'):
                    raise RuntimeError('Unexpected worker')
                url = 'http://' + state['address'] + '/bench'
                for name, count in [('warm', 256), ('measured', measured)]:
                    result = subprocess.run(PHP + [str(client), url, str(count)], capture_output=True, timeout=120)
                    (out / (name + '.json')).write_bytes(result.stdout)
                    (out / (name + '.stderr')).write_bytes(result.stderr)
                    result.check_returncode()
                    row = json.loads(result.stdout)
                    if result.stderr or row['requests'] != count:
                        raise RuntimeError('Invalid client')
                    if pair == 0 and arm == 'prior':
                        proofs[name] = row['response_hash']
                    if proofs[name] != row['response_hash']:
                        raise RuntimeError('Response digest mismatch')
                times[arm] = row['elapsed_ms']
                if server.poll() is not None:
                    raise RuntimeError('Unexpected worker exit')
            finally:
                server.terminate()
                server.wait(timeout=10)
        if (out / 'server.log').stat().st_size:
            raise RuntimeError('Unexpected server diagnostic')
    logs.append(math.log(times['prior'] / times['candidate']))
center = statistics.mean(logs)
radius = 2.093024054408263 * statistics.stdev(logs) / math.sqrt(pairs)
summary = dict(exploratory=True, pairs=pairs, measured=2*pairs*measured, warm=2*pairs*256,
               paired_ratios=list(map(math.exp, logs)), throughput_ratio=math.exp(center),
               two_sided_95=[math.exp(center-radius), math.exp(center+radius)])
(RESULTS / 'summary.json').write_text(json.dumps(summary, indent=2))
print(json.dumps(summary))
