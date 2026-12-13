"""Rehearse deployment and rollback using separate Composer distribution installs."""
import argparse
import hashlib
import io
import json
import os
from pathlib import Path
import platform
import re
import select
import subprocess
import zipfile

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
FIXTURE = ROOT / 'tools/installed-integration/fixture/app'
CLASSES = ('Alpha', 'Beta', 'Leaf', 'Port', 'ProbeFacade', 'Root')
PACKAGE = '0x15f/elide'
PINS = {
    'published': ('e799701a4302d696768024b88521693a0abcafbc', 83, 'v0.1.0-alpha.4'),
    'candidate': ('fd37cc58190e9729d04c0572aeeae1a89d7718d9', 94, 'dev-main'),
}
FRAMEWORKS = {
    '12.77.0': '13b943329224ce9908dc72fadf34c1d4f90c07b9',
    '13.46.0': '7129f8a374a0fa604800440050edb827a3d9113e',
}
COMPOSER = '564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de'
PHP = ['php', '-d', 'display_errors=stderr', '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0']
EXPECTED = [['leaf', 'alpha'], 'alpha', 'alpha', 'beta', 'alpha']
REASON = 'Build format/compiler changed; recompile the application.'


def require(condition, message):
    if not condition:
        raise ValueError(message)


def sha(data):
    return hashlib.sha256(data).hexdigest()


def fingerprint(data):
    return sha(json.dumps(data, sort_keys=True, separators=(',', ':')).encode())


def save(path, data):
    path.write_text(json.dumps(data, indent=2) + '\n')


def production(name):
    return name.startswith(('src/', 'bin/')) or name == 'composer.json'


def tree(directory):
    return {str(p.relative_to(directory)): sha(p.read_bytes())
            for p in sorted(directory.rglob('*')) if p.is_file()}


def source(release):
    data = subprocess.check_output(['git', 'archive', '--format=zip', PINS[release][0],
                                    'src', 'bin', 'composer.json'], cwd=ROOT)
    with zipfile.ZipFile(io.BytesIO(data)) as z:
        return {f: sha(z.read(f)) for f in z.namelist() if not f.endswith('/')}


def fixture(release):
    files = {name + '.php': (FIXTURE / (name + '.php.stub')).read_bytes() for name in CLASSES}
    files['Read.php'] = (HERE / 'Read.php.stub').read_bytes()
    files['Late.php'] = ("<?php\nnamespace App\\ElideProbe;\nfinal class Late { "
                         "public function release(): string { return '" + release + "'; } }\n").encode()
    return files


def setup(work, release, framework, composer, env):
    ref, fmt, version = PINS[release]
    root = work / release
    app = root / 'app/ElideProbe'
    app.mkdir(parents=True)
    for name, data in fixture(release).items():
        (app / name).write_bytes(data)
    project = {
        'name': 'elide-fixture/upgrade',
        'require': {PACKAGE: version, 'laravel/framework': framework},
        'autoload': {'psr-4': {'App\\': 'app/'}}, 'config': {'allow-plugins': False},
    }
    if release == 'candidate':
        archive = work / 'candidate.zip'
        subprocess.run(['git', 'archive', '--format=zip', '-o', archive, ref], cwd=ROOT, check=True,
                       env=dict(os.environ, TZ='UTC'))
        with zipfile.ZipFile(archive) as z:
            metadata = json.loads(z.read('composer.json'))
        package = {k: metadata[k] for k in ('name', 'type', 'require', 'autoload', 'bin')}
        package.update(version=version, dist={'type': 'zip', 'url': archive.as_uri(), 'reference': ref,
                                              'shasum': hashlib.sha1(archive.read_bytes()).hexdigest()})
        project['repositories'] = [{'type': 'package', 'package': package}]
    save(root / 'composer.json', project)
    with (work / (release + '.log')).open('xb') as log:
        def run(*command):
            subprocess.run(['php', *command], cwd=root, env=env, stdout=log, stderr=subprocess.STDOUT,
                           timeout=360, check=True)
        run(composer, 'update', '--prefer-dist', '--no-scripts', '--no-plugins', '--no-dev', '--no-interaction',
            '--classmap-authoritative')
        lock = json.loads((root / 'composer.lock').read_bytes())
        packages = {p['name']: p for p in lock['packages']}
        target = packages.pop(PACKAGE)
        require(target['version'] == version and target['dist']['reference'] == ref
                and target['dist']['type'] == 'zip', 'Distribution pin mismatch')
        if release == 'published':
            require(target['dist']['url'] == f'https://api.github.com/repos/{PACKAGE}/zipball/{ref}',
                    'Unexpected Packagist distribution')
            archive, = (work / 'cache/files' / PACKAGE).glob('*.zip')
        shared = {name: [p['version'], p.get('source', {}).get('reference'), p['dist'].get('reference')]
                  for name, p in packages.items()}
        require(shared['laravel/framework'][1] == FRAMEWORKS[framework], 'Unexpected Laravel source')
        installed = root / 'vendor' / PACKAGE
        inventory = {f: h for f, h in tree(installed).items() if production(f)}
        require(inventory == source(release), 'Installed package differs from the public Git tree')
        with zipfile.ZipFile(archive) as z:
            prefix = z.namelist()[0].split('/')[0] + '/' if release == 'published' else ''
            require(all(sha(z.read(prefix + f)) == h for f, h in inventory.items()), 'Archive differs')
        run('vendor/bin/elide', 'init')
        run('vendor/bin/elide', 'compile', '--json')
        run('vendor/bin/elide', 'verify', '--no-autoload')
    manifest = json.loads((root / '.elide/manifest.json').read_bytes())
    require(manifest['format'] == fmt and manifest['passes'] == ['container', 'facades']
            and not manifest['intrinsics'], 'Unexpected compile profile')
    # The release already occupies its permanent directory. Never move it after compilation.
    for p in [*root.rglob('*'), root]:
        require(not p.is_symlink(), 'Unexpected link inside a release')
        p.chmod(p.stat().st_mode & ~0o222)
    return {'commit': ref, 'format': fmt, 'version': version, 'archive_sha256': sha(archive.read_bytes()),
            'production_sha256': fingerprint(inventory), 'production_files': len(inventory),
            'shared_packages': len(shared), 'dependencies_sha256': fingerprint(shared),
            'manifest_sha256': sha((root / '.elide/manifest.json').read_bytes()),
            'artifacts': manifest['artifacts'], 'before': fingerprint(tree(root)),
            'fixture': fingerprint({f: sha(b) for f, b in fixture(release).items()})}


def exchange(link, target):
    temporary = link.with_name('next')
    temporary.symlink_to(target, target_is_directory=True)
    os.replace(temporary, link)
    require(link.resolve(strict=True) == link.parent / target, 'Release link did not change')


def worker(path, mode, env, switch=None, foreign=None):
    command = [*PHP, HERE / 'probe.php', path, mode]
    if foreign:
        command.append(foreign)
    with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                          env=env, cwd=path.parent) as proc:
        try:
            require(select.select([proc.stdout], [], [], 60)[0], 'Startup timeout')
            first = proc.stdout.readline()
            require(first, 'Worker startup failed: ' + mode)
            row = json.loads(first)
            if switch:
                require(proc.poll() is None and path.resolve(strict=True).name == row['release'],
                        'Worker exited or the active release changed before handoff')
                exchange(path, switch)
                row['handoff'] = [row['release'], path.resolve(strict=True).name]
            out, err = proc.communicate(None if foreign else b'resume\n', timeout=60)
            require(proc.returncode == 0 and not err, 'Unexpected worker failure')
            if foreign:
                require(not out, 'Foreign worker continued after rejection')
            else:
                row['late'] = json.loads(out)
            return row
        except Exception:
            proc.kill()
            _, err = proc.communicate()
            (path.parent / 'worker-error.log').write_bytes(err)
            raise


def protocol():
    return {name: sha((HERE / name).read_bytes()) for name in ('probe.php', 'rehearse.py', 'Read.php.stub')}


def measure(work, framework, composer):
    require(not work.is_relative_to(ROOT), 'Use a fresh private directory outside the checkout')
    require(sha(composer.read_bytes()) == COMPOSER, 'Expected Composer 2.11.4')
    work.mkdir(mode=0o700, parents=True)
    env = {k: os.environ[k] for k in ('PATH', 'LANG', 'SSL_CERT_FILE', 'SSL_CERT_DIR') if k in os.environ}
    env.update(HOME=str(work), TMPDIR=str(work), COMPOSER_HOME=str(work / 'composer'), COMPOSER_CACHE_DIR=str(work / 'cache'),
               COMPOSER_AUTH='{}', COMPOSER_NO_INTERACTION='1')
    php = subprocess.check_output(['php', '-r', 'echo PHP_VERSION;'], env=env).decode()
    report = {'schema': 1, 'php': php, 'framework': framework, 'platform': platform.system(),
              'arch': platform.machine(), 'composer_sha256': COMPOSER, 'protocol': protocol(),
              'releases': {}, 'native': [], 'reject': [], 'switches': []}
    for release in PINS:
        report['releases'][release] = setup(work, release, framework, composer, env)
        report['native'].append(worker(work / release, 'native', env))
    for release, other in [('published', 'candidate'), ('candidate', 'published')]:
        report['reject'].append(worker(work / release, 'reject', env, foreign=work / other))
    link = work / 'current'
    exchange(link, 'published')
    for next_release in ('candidate', 'published', None):
        report['switches'].append(worker(link, 'compiled', env, switch=next_release))
    for release, item in report['releases'].items():
        item['after'] = fingerprint(tree(work / release))
        require(all(not p.stat().st_mode & 0o222 for p in (work / release).rglob('*')), 'Release writable')
    save(work / 'attempt.json', report)
    verify(report)
    save(work / 'proof.json', report)


def verify(report):
    require(report['schema'] == 1 and report['protocol'] == protocol()
            and report['composer_sha256'] == COMPOSER, 'Wrong protocol')
    require(report['framework'] in FRAMEWORKS and re.fullmatch(r'8\.[56]\.\d+', report['php']),
            'Unexpected runtime')
    require(not (report['php'].startswith('8.6.') and report['framework'].startswith('12.')),
            'Unsupported matrix pair')
    releases = report['releases']
    require(set(releases) == set(PINS), 'Wrong release set')
    require(len(report['native']) == len(report['reject']) == 2 and len(report['switches']) == 3,
            'Incomplete sequence')
    initial, _, rollback = report['switches']
    require(initial == dict(rollback, handoff=['published', 'candidate']) and 'handoff' not in rollback,
            'Rollback changed behavior or ownership')
    for i, (release, (commit, fmt, version)) in enumerate(PINS.items()):
        item = releases[release]
        code = source(release)
        require((item['commit'], item['format'], item['version']) == (commit, fmt, version),
                'Unrecognized distribution')
        require(item['production_sha256'] == fingerprint(code) and item['production_files'] == len(code),
                'Production tree changed')
        require(item['before'] == item['after'], 'Immutable release drift')
        require(item['fixture'] == fingerprint({f: sha(b) for f, b in fixture(release).items()}),
                'Fixture changed')
        require(item['shared_packages'] > 0 and item['shared_packages'] == releases['published']['shared_packages']
                and item['dependencies_sha256'] == releases['published']['dependencies_sha256'],
                'Dependency identities changed')
        for name in ('archive_sha256', 'manifest_sha256', 'before', 'dependencies_sha256'):
            require(re.fullmatch('[a-f0-9]{64}', item[name]), 'Invalid digest')
        common = {'release': release, 'format': fmt, 'compiler': code['src/Compiler/Compiler.php'],
                  'php': report['php'], 'framework': report['framework']}
        require(report['reject'][i] == dict(common, rejected=list(PINS)[1-i], reason=REASON, source='native'),
                'Wrong rejection')
        for mode, row in [('native', report['native'][i]), ('compiled', report['switches'][i])]:
            if mode == 'compiled':
                files = item['artifacts']
                owners = {name: files['framework/' + name + '.php'] for name in ('Container', 'Facade')}
                owners['Root'] = files['source/app/ElideProbe/Root.php']
                late = files['source/app/ElideProbe/Late.php']
            else:
                owners = {name: row['owners'][name] for name in ('Container', 'Facade')}
                require(owners == {k: report['native'][0]['owners'][k] for k in owners},
                        'Native SDK owner changed')
                owners['Root'] = sha(fixture(release)['Root.php'])
                late = sha(fixture(release)['Late.php'])
            require(all(re.fullmatch('[a-f0-9]{64}', v) for v in [*owners.values(), late]), 'Missing owner')
            expected = dict(common, mode=mode, owners=owners, values=EXPECTED,
                            late={'marker': release, 'Late': late, 'after': [EXPECTED[0], 'alpha']})
            if mode == 'compiled':
                expected['handoff'] = [release, list(PINS)[1-i]]
            require(row == expected, 'Worker source, cold load or behavior mismatch')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    actions = parser.add_subparsers(dest='action', required=True)
    run = actions.add_parser('run')
    run.add_argument('work', type=Path)
    run.add_argument('framework', choices=FRAMEWORKS)
    run.add_argument('--composer', type=Path, required=True)
    replay = actions.add_parser('verify')
    replay.add_argument('proof', type=Path)
    args = parser.parse_args()
    if args.action == 'run':
        work = args.work.resolve()
        require(not work.exists(), 'Use an unused directory')
        try:
            measure(work, args.framework, args.composer.resolve(strict=True))
        except Exception as exc:
            if work.is_dir() and not work.is_relative_to(ROOT):
                save(work / 'failure.json', {'framework': args.framework, 'error': type(exc).__name__,
                                            'protocol': protocol(), 'status': 'failed'})
            raise
    else:
        verify(json.loads(args.proof.read_bytes()))
    print('Verified installation, both format rejections, immutable upgrade and rollback')
