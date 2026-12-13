"""Portable reproduction. Default is an untimed source check; --measure is explicit."""
import argparse
import datetime
import hashlib
import json
import pathlib
import platform
import shutil
import subprocess
import tempfile
import urllib.request

from analysis import summarize

ROOT = pathlib.Path(__file__).resolve().parent
URL = 'https://raw.githubusercontent.com/0x15f/php-rawdog/610797b932b207f5347c78c2f6b03ebb03682345/src/functions.php'


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def write(path, value):
    path.write_text(json.dumps(value, indent=2) + '\n')


def call(command, stem):
    write(stem.with_suffix('.command.json'), {'command': command})
    try:
        result = subprocess.run(command, capture_output=True, timeout=120)
        stdout, stderr, code = result.stdout, result.stderr, result.returncode
    except subprocess.TimeoutExpired as error:
        stdout, stderr, code = error.stdout or b'', error.stderr or b'', 'TIMEOUT'
    stem.with_suffix('.stdout').write_bytes(stdout)
    stem.with_suffix('.stderr').write_bytes(stderr)
    write(stem.with_suffix('.status.json'), {'exit': code})
    if code != 0 or stderr:
        raise RuntimeError('Subprocess failed; original outputs retained: ' + stem.name)
    return stdout


def main(arguments):
    output = pathlib.Path(arguments.output).resolve() if arguments.output else pathlib.Path(tempfile.mkdtemp(prefix='elide-expression-'))
    if output.is_relative_to(ROOT.parents[1]):
        raise ValueError('Use a fresh output outside this repository; fetched dependency source is not published here.')
    if arguments.output:
        output.mkdir(parents=True, exist_ok=False)
    status = {'status': 'STARTED', 'timing_started': False, 'started_at': datetime.datetime.now(datetime.timezone.utc).isoformat()}
    failure = None
    try:
        php = shutil.which(arguments.php)
        if not php:
            raise ValueError('PHP binary not found')
        autoload = pathlib.Path(arguments.autoload).resolve()
        if not autoload.is_file():
            raise ValueError('Install isolated Composer dependencies or supply --autoload')
        version = call([php, '-r', 'echo PHP_VERSION;'], output / 'php-version').decode()
        if version != '8.5.13':
            raise ValueError('This historical fixed protocol requires PHP 8.5.13; use a separately declared experiment for other versions.')
        historical = json.loads((ROOT / 'data/protocol.json').read_text())
        certificate = json.loads((ROOT / 'data/source-certificate.json').read_text())
        helper = output / 'rawdog-functions.php'
        if arguments.rawdog_file:
            content = pathlib.Path(arguments.rawdog_file).read_bytes()
        else:
            with urllib.request.urlopen(URL, timeout=30) as response:
                content = response.read(65537)
        if len(content) > 65536 or hashlib.sha256(content).hexdigest() != certificate['rawdog_sha256']:
            raise ValueError('Pinned public rawdog helper bytes differ')
        helper.write_bytes(content)
        source = json.loads(call([php, str(ROOT / 'prepare.php'), '--autoload', str(autoload), '--output', str(output), '--rawdog', str(helper)], output / 'prepare'))
        flags = historical['configs']['opcache-jit-off']
        functional = json.loads(call([php, *flags, str(ROOT / 'worker.php'), '--root', str(output / 'fixture'), '--rawdog', str(helper), '--arm', 'elide', '--count', '100', '--functional', '--without-rawdog'], output / 'dependency-free-functional'))
        if functional['timing_executed'] or functional['rawdog_loaded'] or functional['checksum'] != 900:
            raise ValueError('Dependency-free untimed activation failed')
        protocol = dict(historical)
        protocol.update(campaign='separate_reproduction', historical_protocol_sha256=digest(ROOT / 'data/protocol.json'), source_check=source, files={name: digest(ROOT / name) for name in ['run.py', 'worker.php', 'prepare.php', 'analysis.py', 'loop-template.txt']}, host={'os': platform.system(), 'release': platform.release(), 'machine': platform.machine(), 'php_binary_sha256': digest(pathlib.Path(php).resolve())})
        write(output / 'protocol.json', protocol)
        protocol_hash = digest(output / 'protocol.json')
        if not arguments.measure:
            status.update(status='PREPARED-NOT-MEASURED', protocol_sha256=protocol_hash)
            return
        status.update(timing_started=True, protocol_sha256=protocol_hash)
        write(output / 'status.json', status)
        observations = []
        for configuration, flags in protocol['configs'].items():
            folder = output / configuration
            folder.mkdir()
            for index, order in enumerate(protocol['arm_orders'], 1):
                for position, arm in enumerate(order, 1):
                    stem = folder / f'{index:02d}-{position}-{arm}'
                    command = [php, *flags, str(ROOT / 'worker.php'), '--root', str(output / 'fixture'), '--rawdog', str(helper), '--arm', arm, '--count', str(protocol['measured_iterations_per_worker'])]
                    row = json.loads(call(command, stem))
                    if row['iterations'] != 1000000 or row['warm_iterations'] != 4096 or row['checksum'] != 9000000 or not row['opcache_enabled'] or not row['rawdog_loaded'] or row['elapsed_ns'] <= 0:
                        raise ValueError('Worker correctness/runtime mismatch')
                    if bool(row['jit']['on']) != (configuration == 'opcache-tracing-jit'):
                        raise ValueError('Requested JIT state did not activate')
                    expected = source['source_hashes']['.elide/source/app/ElideCase.php' if arm == 'elide' else 'app/' + ('RawdogCase.php' if arm == 'rawdog' else 'DirectCase.php')]
                    if row['loaded_source_sha256'] != expected:
                        raise ValueError('Expected measured source did not activate')
                    row.update(id=f'{configuration}/{stem.name}', configuration=configuration, block=index, position=position, exit=0)
                    observations.append(row)
        # No aggregate or acceptance decision is calculated until BOTH configurations finish.
        write(output / 'observations.json', {'schema': 1, 'observations': observations})
        write(output / 'summary.json', summarize(observations, protocol))
        status['status'] = 'COMPLETE'
    except BaseException as error:
        failure = str(error)
        status.update(status='FAILED_RETAINED', reason=failure)
    finally:
        status['ended_at'] = datetime.datetime.now(datetime.timezone.utc).isoformat()
        write(output / 'status.json', status)
        print(json.dumps({'output': str(output), **status}))
    if failure:
        raise SystemExit(1)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', default='php')
    parser.add_argument('--autoload', default=str(ROOT.parents[1] / 'vendor/autoload.php'))
    parser.add_argument('--rawdog-file', help='Optional existing helper file; its pinned SHA is still required')
    parser.add_argument('--output', help='Fresh directory outside the repository; default is a fresh system temporary directory')
    parser.add_argument('--measure', action='store_true', help='Explicitly run the original fixed 180-worker campaign')
    main(parser.parse_args())
