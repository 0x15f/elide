"""Compare freshly installed Elide distributions using both Octane alias fixtures."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import zipfile

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import rehearse as core

FIXTURE = core.ROOT / 'benchmarks/octane/defaults'
STUBS = ('app/AliasMiddleware.php', 'app/SplitMiddleware.php', 'bootstrap/SplitAccessor.php')
core.PINS['candidate'] = ('73d29254a70fe9063c3bcdd772ab6a70eb878c49', 97, '0.1.0-alpha.5')
ARMS = {'published': 'published', 'workaround': 'published', 'candidate': 'candidate'}
require = core.require


def protocol():
    files = [Path(__file__), HERE / 'probe.php', HERE.parent / 'rehearse.py',
             *(FIXTURE / (Path(path).name + '.stub') for path in STUBS)]
    return {p.name: core.sha(p.read_bytes()) for p in files}


def install(work, arm, framework, composer, env):
    release = ARMS[arm]
    ref, fmt, version = core.PINS[release]
    root = work / arm
    for path in STUBS:
        target = root / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes((FIXTURE / (target.name + '.stub')).read_bytes())
    project = {'name': 'elide-fixture/alias', 'require': {core.PACKAGE: version, 'laravel/framework': framework},
               'autoload': {'classmap': ['app/'], 'files': [STUBS[-1]]}, 'config': {'allow-plugins': False}}
    if release == 'candidate':
        archive = work / 'candidate.zip'
        subprocess.run(['git', '--no-replace-objects', 'archive', '--format=zip', '-o', archive, ref],
                       cwd=core.ROOT, check=True, env=dict(os.environ, TZ='UTC'))
        with zipfile.ZipFile(archive) as z:
            metadata = json.loads(z.read('composer.json'))
        package = {key: metadata[key] for key in ('name', 'type', 'require', 'autoload', 'bin')}
        package.update(version=version, dist={'type': 'zip', 'url': archive.as_uri(), 'reference': ref,
                                             'shasum': hashlib.sha1(archive.read_bytes()).hexdigest()})
        project['repositories'] = [{'type': 'package', 'package': package}]
    core.save(root / 'composer.json', project)
    with (work / (arm + '.log')).open('xb') as log:
        def run(*command):
            subprocess.run([*core.PHP, *command], cwd=root, env=env, check=True,
                           stdout=log, stderr=subprocess.STDOUT, timeout=360)
        run(composer, 'update', '--prefer-dist', '--no-scripts', '--no-plugins', '--no-dev', '--no-interaction',
            '--classmap-authoritative')
        lock = {p['name']: p for p in json.loads((root / 'composer.lock').read_bytes())['packages']}
        target = lock.pop(core.PACKAGE)
        require(target['dist']['type'] == 'zip' and target['version'] == version
                and target['dist']['reference'] == ref, 'Unexpected distribution')
        if release == 'published':
            require(target['dist']['url'] == f'https://api.github.com/repos/{core.PACKAGE}/zipball/{ref}',
                    'Unexpected Packagist URL')
            archive, = (work / 'cache/files' / core.PACKAGE).glob('*.zip')
        deps = {n: [p['version'], p['source']['reference'], p['dist']['reference']] for n, p in lock.items()}
        require(deps['laravel/framework'][1:] == [core.FRAMEWORKS[framework]] * 2, 'Framework drift')
        files = {p: h for p, h in core.tree(root / 'vendor' / core.PACKAGE).items() if core.production(p)}
        require(files == core.source(release), 'Installed package differs from pinned source')
        with zipfile.ZipFile(archive) as z:
            prefix = z.namelist()[0].split('/')[0] + '/' if release == 'published' else ''
            require(all(core.sha(z.read(prefix + f)) == h for f, h in files.items()), 'Archive drift')
        run('vendor/bin/elide', 'init')
        config = root / 'elide.php'
        if arm == 'workaround':
            original = config.read_text()
            require(original.count("['container', 'facades']") == 1, 'Default profile changed')
            config.write_text(original.replace("['container', 'facades']", "['container']"))
        run('vendor/bin/elide', 'compile', '--json')
        run('vendor/bin/elide', 'verify', '--json')
        manifest = json.loads((root / '.elide/manifest.json').read_bytes())
        require(manifest['format'] == fmt and manifest['compiler'] == version.lstrip('v')
                and not manifest['intrinsics'], 'Unexpected compiler profile')
        data = {'commit': ref, 'version': version, 'format': fmt, 'archive_sha256': core.sha(archive.read_bytes()),
                'production_sha256': core.fingerprint(files), 'shared_packages': len(deps),
                'dependencies_sha256': core.fingerprint(deps), 'passes': manifest['passes'],
                'artifacts': {k: v for k, v in manifest['artifacts'].items() if k.startswith('framework/')}}
        for mode in ('native', 'compiled'):
            data[mode] = json.loads(subprocess.check_output([*core.PHP, HERE / 'probe.php', mode],
                                                           cwd=root, env=env, stderr=log, timeout=60))
        return data


def measure(work, framework, composer):
    require(not work.is_relative_to(HERE.parents[2]), 'Use an unused private directory outside the checkout')
    require(core.sha(composer.read_bytes()) == core.COMPOSER, 'Expected Composer 2.11.4')
    work.mkdir(mode=0o700, parents=True)
    env = {k: os.environ[k] for k in ('PATH', 'LANG', 'SSL_CERT_FILE', 'SSL_CERT_DIR') if k in os.environ}
    env.update(HOME=str(work), TMPDIR=str(work), COMPOSER_HOME=str(work / 'composer'), COMPOSER_CACHE_DIR=str(work / 'cache'),
               COMPOSER_AUTH='{}', COMPOSER_NO_INTERACTION='1')
    php = subprocess.check_output(['php', '-r', 'echo PHP_VERSION;'], env=env).decode()
    report = {'php': php, 'framework': framework, 'protocol': protocol(), 'composer_sha256': core.COMPOSER,
              'arms': {arm: install(work, arm, framework, composer, env) for arm in ARMS}}
    core.save(work / 'attempt.json', report)
    verify(report)
    core.save(work / 'proof.json', report)


def verify(report):
    require(report['framework'] in core.FRAMEWORKS and re.fullmatch(r'8\.5\.\d+', report['php']), 'Runtime drift')
    require(report['protocol'] == protocol() and report['composer_sha256'] == core.COMPOSER, 'Protocol drift')
    arms = report['arms']
    require(set(arms) == set(ARMS), 'Incomplete comparison')
    for arm, release in ARMS.items():
        row = arms[arm]
        require((row['commit'], row['format'], row['version']) == core.PINS[release]
                and row['production_sha256'] == core.fingerprint(core.source(release)), 'Distribution drift')
        require(row['shared_packages'] > 0 and row['shared_packages'] == arms['published']['shared_packages']
                and row['dependencies_sha256'] == arms['published']['dependencies_sha256'], 'Dependency drift')
        require(row['archive_sha256'] == arms[release]['archive_sha256']
                and re.fullmatch('[a-f0-9]{64}', row['archive_sha256']), 'Unexpected archive')
        overlay = arm != 'workaround'
        require(row['passes'] == (['container', 'facades'] if overlay else ['container']), 'Wrong configuration')
        require(set(row['artifacts']) == ({'framework/Container.php', 'framework/Facade.php'} if overlay
                                         else {'framework/Container.php'}), 'Unexpected overlays')
        for mode in ('native', 'compiled'):
            generated = mode == 'compiled'
            owners = {'Container': 'generated' if generated else 'native',
                      'Facade': 'generated' if generated and overlay else 'native'}
            wrong = generated and arm == 'published'
            expected = [{name: ','.join([('other' if wrong else name) + '-' + generation] * 2)
                         for name in ('alias', 'split')} for generation in ('first', 'second')]
            require(row[mode] == {'owners': owners, 'observations': expected}, 'Wrong service or origin')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, help='Git checkout containing the pinned release PR and alpha.4')
    actions = parser.add_subparsers(dest='action', required=True)
    run = actions.add_parser('run')
    run.add_argument('work', type=Path)
    run.add_argument('framework', choices=core.FRAMEWORKS)
    run.add_argument('--composer', type=Path, required=True)
    actions.add_parser('verify').add_argument('report', type=Path)
    args = parser.parse_args()
    os.environ['GIT_NO_REPLACE_OBJECTS'] = '1'
    if args.source:
        core.ROOT = args.source.resolve(strict=True)
    if args.action == 'run':
        measure(args.work.resolve(), args.framework, args.composer.resolve(strict=True))
    else:
        verify(json.loads(args.report.read_bytes()))
    print('Verified alpha.4 failures, container-only fallback and alpha.5 service identities')
