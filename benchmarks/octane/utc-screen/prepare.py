"""Materialize the two exact comparison revisions outside the current checkout."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import platform
import shutil
import subprocess

HERE = Path(__file__).resolve().parent
BASE = 'fd37cc58190e9729d04c0572aeeae1a89d7718d9'
UTC = '43b1e39131d376562e0364aead85c30b94f72764'
PATCH = 'c9a046747a0cc29a10529931bbf998742be72d83f238ce2e2f037a6a011bf31f'
COMPOSER = '564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de'
ARM64 = 'a808f59977f287a85f770e13ac145bb5431a7bfc1f067520443df469c02f21f8'
AMD64 = 'feab1da432e89e2de60c795400be1f4b00d6bc76f50c79c0692c186fa3cce0b1'


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def check(condition, message):
    if not condition:
        raise ValueError(message)


def read(path):
    return json.loads(path.read_bytes())


def run(*args, **opts):
    subprocess.run(args, check=True, **opts)


def sources(repo, work):
    check(not work.exists() and not work.is_relative_to(repo), 'Use a fresh directory outside the checkout')
    check(digest(HERE / 'immutable-utc.patch') == PATCH, 'Unexpected source patch')
    work.mkdir(mode=0o700, parents=True)
    src = work / 'source'
    run('git', 'clone', '-q', '--no-checkout', '--no-hardlinks', repo, src)

    def git(*args, **opts):
        return subprocess.check_output(['git', '-c', 'core.hooksPath=/dev/null', *args], cwd=src, **opts).decode().strip()

    git('checkout', '--detach', '-q', BASE)
    git('apply', '--index', HERE / 'immutable-utc.patch')
    compiler = src / 'src/Compiler/Compiler.php'
    data = compiler.read_bytes()
    check(data.count(b'public const FORMAT = 94;') == 1, 'Unexpected format')
    compiler.write_bytes(data.replace(b'public const FORMAT = 94;', b'public const FORMAT = 95;'))
    git('add', 'src/Compiler/Compiler.php')
    env = dict(os.environ, TZ='America/New_York')
    for role in ['AUTHOR', 'COMMITTER']:
        env.update({f'GIT_{role}_NAME': 'Elide diagnostic', f'GIT_{role}_EMAIL': 'comparison@example.invalid',
                    f'GIT_{role}_DATE': '1797143329 -0500'})
    candidate = git('commit-tree', git('write-tree'), '-p', BASE, '-m',
                    'test: evaluate guarded immutable UTC conversion on installed Octane', env=env)
    check(candidate == UTC, 'Cannot reproduce candidate commit')
    git('checkout', '--detach', '-q', UTC)
    check(not git('status', '--porcelain'), 'Source tree changed')
    plan = read(HERE / 'records/plan.json')
    for filename in ['screen.py', 'witness.php', 'immutable-utc.patch']:
        shutil.copyfile(HERE / (filename + '.txt' if filename == 'witness.php' else filename), work / filename)
    octane = src / 'benchmarks/octane'
    for name, sha in plan['files'].items():
        file = work / name if (work / name).exists() else octane / name
        check(digest(file) == sha, 'Protocol drift: ' + name)
    expected = read(HERE / 'records/before.json')
    for arm, revision in [('base', BASE), ('utc', UTC)]:
        destination = work / arm
        destination.mkdir()
        archive = destination / 'elide-candidate.zip'
        git('archive', '--format=zip', '--output=' + str(archive), revision, env=env)
        check(digest(archive) == expected[arm]['archive'], 'Archive differs, check Git version and timezone')
        (destination / 'commit').write_text(revision + '\n')
    context = work / 'context'
    context.mkdir()
    recipe = (octane / 'Dockerfile.runtime').read_text().replace(AMD64, ARM64)
    recipe += '\n' + (src / 'benchmarks/kernel-profile/Dockerfile.append').read_text()
    (context / 'Dockerfile').write_text(recipe)
    check(digest(context / 'Dockerfile') == '6d2cd97e4fa59e219d0752f1ba8c18f0062252d4a422586903ac5275735d7b84',
          'Runtime recipe changed')
    for name in ['setup.sh', 'start.sh']:
        shutil.copyfile(octane / name, context / name)
    shutil.copytree(octane / 'fixture', context / 'fixture')
    print('Verified source identities and archives', BASE, UTC)


def download(url, file, sha):
    run('curl', '-fsSL', '--proto', '=https', '--max-time', '90', url, '-o', file)
    check(digest(file) == sha, 'Download digest mismatch')


def setup(work):
    check(platform.machine() in ('aarch64', 'arm64'), 'Use a native Linux ARM64 Docker host or ARM Mac')
    context = work / 'context'
    download('https://pecl.php.net/get/excimer-1.2.6.tgz', context / 'excimer-1.2.6.tgz',
             '7b5fe1f68f2b1a62bd0394d4bf165eafe6b7ceb3fc20ab885e733d356db0d034')
    download('https://getcomposer.org/download/2.11.4/composer.phar', work / 'composer.phar', COMPOSER)
    run('docker', 'build', '--platform', 'linux/arm64', '--build-arg', 'OCTANE_EXTENSION=swoole',
        '--iidfile', work / 'image', context)
    image = (work / 'image').read_text().strip()
    run('docker', 'run', '--rm', '--network=none', image, 'php', '-r',
        'exit(php_uname("m")==="aarch64" && !extension_loaded("excimer") && !extension_loaded("xdebug") ? 0 : 1);')
    for arm in ['base', 'utc']:
        dest = work / arm
        shutil.copyfile(work / 'composer.phar', dest / 'composer.phar')
        run('docker', 'run', '--rm', '--user', f'{os.getuid()}:{os.getgid()}', '-e', 'HOME=/tmp',
            '-e', 'OCTANE_OWNERSHIP=true', '-v', f'{dest}:/work', image, 'sh', '/opt/octane/setup.sh',
            (dest / 'commit').read_text().strip())
        app = dest / 'apps/elide'
        dependencies = {p['name']: {'version': p['version'], 'reference': p.get('source', {}).get('reference')}
                        for p in read(app / 'composer.lock')['packages'] if p['name'] != '0x15f/elide'}
        check(dependencies == read(HERE / 'records/shared-packages.json'), 'Historical dependencies changed')
        shutil.copyfile(app / 'bootstrap/ownership.php', app / 'bootstrap/ownership-original.php')
    run('python3', '-B', work / 'screen.py', 'test')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--repo', type=Path, default=HERE.parents[2])
    parser.add_argument('--sources-only', action='store_true')
    args = parser.parse_args()
    destination = args.work.resolve()
    sources(args.repo.resolve(strict=True), destination)
    if not args.sources_only:
        setup(destination)
