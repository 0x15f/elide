"""Run the release scenarios against independent copies of an installed distribution."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
SCENARIOS = ('defaults', 'transactions', 'web', 'queue')


def require(condition, message):
    if not condition:
        raise ValueError(message)


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def inventory(directory):
    return {str(path.relative_to(directory)): digest(path)
            for base in ('bin', 'src', 'composer.json')
            for path in sorted((directory / base).rglob('*') if (directory / base).is_dir()
                               else [directory / base]) if path.is_file()}


def baseline(base):
    app = base / 'application'
    report = json.loads((base / 'report.json').read_bytes())
    require(report['status'] == 'passed' and report['package_distribution_mode'] == 'pinned-candidate-archive',
            'Required installed distribution gate did not pass')
    expected = inventory(ROOT)
    require(expected == report['package_archive']['production_files_sha256']
            == inventory(app / 'vendor/0x15f/elide'), 'Production source mismatch')
    require(digest(app / 'composer.lock') == report['dependencies']['composer_lock_sha256'],
            'Installed dependency lock changed')
    require(digest(base / 'archive/elide.zip') == report['package_archive']['sha256'],
            'Installed distribution archive changed')
    require(subprocess.check_output(['php', '-r', 'echo PHP_VERSION;']).decode()
            == report['runtime_settings']['php'], 'PHP runtime mismatch')
    return report


def run(base, output):
    require(not output.is_relative_to(ROOT) and not output.is_relative_to(base),
            'Use a fresh output directory outside the checkout and baseline')
    output.mkdir(parents=True, exist_ok=False, mode=0o700)
    report = baseline(base)
    public = output / 'proof'
    public.mkdir()
    production = report['package_archive']['production_files_sha256']
    record = {
        'schema': 1, 'status': 'running', 'commit': report['package_commit'],
        'runtime': report['requested_pair'], 'php': report['runtime_settings']['php'],
        'scaffold': report['scaffold']['version'],
        'framework_ref': report['dependencies']['framework_source_reference'],
        'archive_sha256': report['package_archive']['sha256'],
        'lock_sha256': report['dependencies']['composer_lock_sha256'],
        'production_files': production,
        'scenarios': {},
    }
    for name in SCENARIOS:
        private = output / name
        private.mkdir()
        app = private / 'application'
        shutil.copytree(base / 'application', app, ignore=shutil.ignore_patterns('.elide-*'))
        env = {key: os.environ[key] for key in ('PATH', 'LANG', 'LC_ALL', 'TMPDIR') if key in os.environ}
        env.update(HOME=str(private), APP_ENV='production', APP_DEBUG='false',
                   DB_CONNECTION='sqlite', DB_DATABASE=str(app / 'database/database.sqlite'),
                   COMPOSER_DISABLE_NETWORK='1')
        try:
            with (private / 'stdout').open('xb') as out, (private / 'stderr').open('xb') as err:
                subprocess.run([sys.executable, '-B', HERE / name / 'run.py', app, private / 'results'],
                               env=env, cwd=ROOT, stdout=out, stderr=err, check=True, timeout=240)
            summary = private / 'results/summary.json'
            require(summary.is_file() and not summary.is_symlink(), 'Missing fixture evidence')
            data = json.loads(summary.read_bytes())
            require(data['status'] == 'pass', 'Scenario did not pass')
            require(inventory(app / 'vendor/0x15f/elide') == production
                    and digest(app / 'composer.lock') == record['lock_sha256'], 'Installed source drift')
            require(all(str(p) not in json.dumps(data) for p in (ROOT, base, output)), 'Local path in proof')
            shutil.copyfile(summary, public / f'{name}.json')
            record['scenarios'][name] = {'status': 'pass', 'sha256': digest(summary)}
        except (OSError, subprocess.SubprocessError, ValueError, KeyError, TypeError) as error:
            record['scenarios'][name] = {'status': 'failed', 'error': type(error).__name__}
            (private / 'error.txt').write_text(str(error))
        print(name, record['scenarios'][name]['status'], flush=True)
    record['status'] = 'pass' if all(s['status'] == 'pass' for s in record['scenarios'].values()) else 'failed'
    (public / 'manifest.json').write_text(json.dumps(record, indent=2) + '\n')
    require(record['status'] == 'pass', 'One or more installed scenarios failed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('baseline', type=Path, help='Completed tools/installed-integration/run.py output')
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    run(args.baseline.resolve(strict=True), args.output.resolve())
