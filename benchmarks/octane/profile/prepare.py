"""Build an isolated Octane diagnostic image and install the two pinned fixture applications."""
from pathlib import Path
import argparse
import hashlib
import json
import os
import platform
import shutil
import subprocess

HERE = Path(__file__).resolve().parent
OCTANE = HERE.parent
ROOT = OCTANE.parents[1]
COMMIT = '30a8a4f7d1389152f2cba9c2f4d5cb8006053e02'
ARCH = {
    'amd64': 'feab1da432e89e2de60c795400be1f4b00d6bc76f50c79c0692c186fa3cce0b1',
    'arm64': 'a808f59977f287a85f770e13ac145bb5431a7bfc1f067520443df469c02f21f8',
}


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def download(path, url, expected):
    subprocess.run(['curl', '-fsSL', '--proto', '=https', '--max-time', '90', url, '-o', path], check=True)
    if digest(path) != expected:
        raise ValueError(f'Download changed: {path.name}')


def prepare(work, extension, arch):
    if not work.is_absolute() or work.is_relative_to(ROOT) or ':' in str(work):
        raise ValueError('Use a fresh absolute directory outside the checkout')
    if arch == 'amd64' and (platform.system(), platform.machine()) != ('Linux', 'x86_64'):
        raise ValueError('Use a Linux x86_64 host for the x86_64 profile')
    if arch == 'arm64' and platform.machine() not in ('arm64', 'aarch64'):
        raise ValueError('Use an ARM host for the separate local diagnostic')
    work.mkdir(mode=0o700)
    results = work / 'results'
    context = work / 'context'
    results.mkdir()
    context.mkdir()
    # Only the diagnostic code comes from the current checkout.
    sources = ['client.py', 'analyze.py', 'run_arm.py', 'start.sh', 'setup.sh', 'Dockerfile.runtime']
    sources += [p for p in subprocess.check_output(
        ['git', 'ls-tree', '-r', '--name-only', COMMIT, 'fixture'], cwd=OCTANE, text=True).splitlines()]
    for name in sources:
        data = subprocess.check_output(['git', 'show', f'{COMMIT}:benchmarks/octane/{name}'], cwd=ROOT)
        if (OCTANE / name).read_bytes() != data:
            raise ValueError(f'Fixture drift: {name}')
        dest = context / name
        dest.parent.mkdir(exist_ok=True, parents=True)
        dest.write_bytes(data)
    dockerfile = (context / 'Dockerfile.runtime').read_text()
    if dockerfile.count(ARCH['amd64']) != 1:
        raise ValueError('Unexpected PHP base')
    extra = subprocess.check_output(['git', 'show', f'{COMMIT}:benchmarks/kernel-profile/Dockerfile.append'],
                                    cwd=ROOT, text=True)
    (context / 'Dockerfile').write_text(dockerfile.replace(ARCH['amd64'], ARCH[arch]) + '\n' + extra)
    download(context / 'excimer-1.2.6.tgz', 'https://pecl.php.net/get/excimer-1.2.6.tgz',
             '7b5fe1f68f2b1a62bd0394d4bf165eafe6b7ceb3fc20ab885e733d356db0d034')
    download(work / 'composer.phar', 'https://getcomposer.org/download/2.11.4/composer.phar',
             '564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de')
    archive = work / 'elide-candidate.zip'
    subprocess.run(['git', 'archive', '--format=zip', '-o', archive, COMMIT],
                   cwd=ROOT, env=dict(os.environ, TZ='UTC'), check=True)
    inputs = {'commit': COMMIT, 'archive': digest(archive), 'extension': extension, 'arch': arch,
              'base': ARCH[arch], 'composer': digest(work / 'composer.phar'),
              'files': {str(p.relative_to(context)): digest(p) for p in sorted(context.rglob('*')) if p.is_file()}}
    (results / 'inputs.json').write_text(json.dumps(inputs, indent=2) + '\n')
    with (work / 'build.log').open('xb') as log:
        subprocess.run(['docker', 'build', '--platform', 'linux/' + arch, '--build-arg',
                        'OCTANE_EXTENSION=' + extension, '--iidfile', results / 'image', context],
                       stdout=log, stderr=subprocess.STDOUT, check=True)
    image = (results / 'image').read_text().strip()
    with (work / 'setup.log').open('xb') as log:
        subprocess.run(['docker', 'run', '--rm', '--user', f'{os.getuid()}:{os.getgid()}',
                        '-e', 'HOME=/tmp', '-v', f'{work}:/work', image, 'sh', '/opt/octane/setup.sh', COMMIT],
                       stdout=log, stderr=subprocess.STDOUT, check=True)
    for name in ('dependency-parity.json', 'runtime.json'):
        shutil.copyfile(work / name, results / name)
    print('Prepared diagnostic', image)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('extension', choices=('swoole', 'openswoole'))
    parser.add_argument('--arch', choices=ARCH, default='amd64')
    args = parser.parse_args()
    prepare(args.work.resolve(), args.extension, args.arch)
