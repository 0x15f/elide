"""Run the Octane lifecycle oracle with an installed CLI-defaults build."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

HERE = Path(__file__).resolve().parent
OCTANE = HERE.parent
BASE = '0a7cbc8cb3a50ee45583b406433e9c68d504712f'
REVISION = '17e105212a4ebbfcbc61d7b527e051ab79809270'
VERSION = '1.0.0-rc.1'
CONFIG = '2f7fe0e4c8d0511bfc2900d0425f89317d1d2c2c3576b8c8ab7a902b639cce97'
RAW = '0x15f/rawdog'
ELIDE = '0x15f/elide'
EXPECTED = {
    'compiler': VERSION, 'format': 97, 'passes': ['container', 'facades'],
    'intrinsics': [], 'sources': ['app'], 'output': '.elide',
}
PRODUCTION = '6ae6872dd06ff3d9a31242a01be1f104b2b8ff4b64db45828186f97b15015706'
DECISIONS = [
    ['facades', 'compiled', r'Bench\AliasFacade::identity'],
    ['facades', 'compiled', r'Bench\SplitFacade::identity'],
    ['facades', 'compiled', r'Bench\LifecycleFacade::read'],
    ['container', 'fallback', 'namespace-helper-binding'],
    ['container-callbacks', 'compiled', r'Illuminate\Container\Container::fireResolvingCallbacks'],
    ['facade-roots', 'compiled', r'Illuminate\Support\Facades\Facade::getFacadeRoot'],
]
ARTIFACTS = {
    'framework/Facade.php': '3ff0af90fb6b32a9fe2380174a2371b2e5e46c086fd02dab3cbdd721a196ccc7',
    'framework/Container.php': 'f2d1e7c46e768d263995b331483d08a7fa86ead85f5568d2a245df785803d261',
    'source/app/AliasMiddleware.php': '3e757a4d228d0f6916675d7b7828a691e4d3a91d3423399e44e3caf5c6f55a77',
    'source/app/SplitMiddleware.php': 'c3fa68015bd2c822476dda650a235d6031c299e6f62aa4f7d68bc19a49af0ab3',
    'source/app/Lifecycle.php': 'ecc0e870031f9613dcf6c7d2762559e86578122a1fa33fedd7ffa9350ffeced1',
    'source/app/Workload.php': 'a9d54842e4273641df10059f556f66529b7fc064a7d83c9567d524faa4c9ddf3',
}
FILES = tuple(ARTIFACTS)


def require(condition, reason):
    if not condition:
        raise ValueError(reason)


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def read(path):
    return json.loads(path.read_bytes())


def edit(path, replacements):
    source = path.read_text()
    for original, replacement in replacements:
        require(source.count(original) == 1, 'Protocol drift in ' + path.name)
        source = source.replace(original, replacement)
    path.write_text(source)


def freeze(work):
    root = OCTANE.parents[1]
    subprocess.run(['git', 'merge-base', '--is-ancestor', BASE, 'HEAD'], cwd=root, check=True)
    with tempfile.TemporaryDirectory() as temp:
        checkout = Path(temp) / 'preview'
        revision = subprocess.check_output([sys.executable, '-B', root / 'tools/stable/prepare_preview.py',
                                            BASE, checkout, VERSION], text=True).strip()
        require(revision == REVISION and installed(checkout) == PRODUCTION, 'Preview drift')
        with (work / 'elide-candidate.zip').open('xb') as archive:
            subprocess.run(['git', 'archive', '--format=zip', REVISION], cwd=checkout, stdout=archive, check=True)
        (work / 'results/commit').write_text(revision + '\n')


def prepare(protocol, *, split=True):
    """Adapt the dependency and health expectations in an isolated copy only."""
    shutil.copytree(OCTANE / 'fixture', protocol / 'fixture', ignore=shutil.ignore_patterns('__pycache__'))
    for name in ('setup.sh', 'start.sh', 'lifecycle.py', 'run_arm.py'):
        shutil.copyfile(OCTANE / name, protocol / name)
    shutil.copyfile(HERE / 'AliasMiddleware.php.stub', protocol / 'fixture/AliasMiddleware.php')
    edit(protocol / 'fixture/bootstrap.php', [
        ('$m->append(ProbeMiddleware::class);',
         '$m->append(ProbeMiddleware::class);\n    $m->append(\\Bench\\AliasMiddleware::class);'),
    ])
    edit(protocol / 'lifecycle.py', [
        ("'body_sha256': digest(body)", "'alias': response.getheader('X-Bench-Alias'), 'body_sha256': digest(body)"),
        ("'body_sha256': digest(expected(number, phase))",
         "'alias': f'alias-q{number:04d},alias-q{number:04d}', 'body_sha256': digest(expected(number, phase))"),
        ("'HealthController.php', 'Models.php'):", "'HealthController.php', 'Models.php', 'AliasMiddleware.php'):"),
        ("'app/HealthController.php', 'bootstrap/app.php'", "'app/HealthController.php', 'app/AliasMiddleware.php', 'bootstrap/app.php'"),
    ])
    edit(protocol / 'fixture/prepare.py', [
        ('("HealthController.php", "Models.php")', '("HealthController.php", "Models.php", "AliasMiddleware.php")'),
        ('version="dev-octane-candidate"', f'version="{VERSION}"'),
        ('    if arm == "rawdog":\n        manifest["require"]["0x15f/rawdog"] = "0.1.0"\n    else:',
         '    manifest["require"]["0x15f/rawdog"] = "0.1.0"\n    if arm == "elide":'),
        ('    (root / "elide.php").write_bytes((FIXTURE / "elide.php").read_bytes())', ''),
        ('[p for p in lock("rawdog") if p["name"] != "0x15f/rawdog"]', 'lock("rawdog")'),
        ('extras["rawdog"] != ["0x15f/rawdog"]', 'extras["rawdog"] != []'),
    ])
    edit(protocol / 'setup.sh', [
        ('stage elide-compile php -d memory_limit=1G vendor/bin/elide compile --boot --json',
         'stage elide-init php vendor/bin/elide init\n'
         '        stage elide-compile php -d memory_limit=1G vendor/bin/elide compile --json'),
    ])
    edit(protocol / 'run_arm.py', [
        ('"rawdog_installed": baseline', '"rawdog_installed": True'),
        ('"rawdog_function": baseline', '"rawdog_function": True'),
        ('"raw_compiled": not baseline', '"raw_compiled": False'),
        ('"rawdog_calls": 3 if baseline else 0', '"rawdog_calls": 3'),
    ])

    if split:
        for name in ('SplitMiddleware.php', 'SplitAccessor.php'):
            shutil.copyfile(HERE / (name + '.stub'), protocol / 'fixture' / name)
        edit(protocol / 'fixture/bootstrap.php', [
            ('$m->append(\\Bench\\AliasMiddleware::class);',
             '$m->append(\\Bench\\AliasMiddleware::class);\n    $m->append(\\Bench\\SplitMiddleware::class);'),
        ])
        edit(protocol / 'fixture/prepare.py', [
            ('"AliasMiddleware.php"):', '"AliasMiddleware.php", "SplitMiddleware.php"):'),
            ('    dump(root / "composer.json", manifest)',
             '    manifest["autoload"]["files"] = ["bootstrap/SplitAccessor.php"]\n'
             '    (root / "bootstrap/SplitAccessor.php").write_bytes((FIXTURE / "SplitAccessor.php").read_bytes())\n'
             '    dump(root / "composer.json", manifest)'),
        ])
        edit(protocol / 'lifecycle.py', [
            ("'body_sha256': digest(body)", "'split': response.getheader('X-Bench-Split'), 'body_sha256': digest(body)"),
            ("'body_sha256': digest(expected(number, phase))",
             "'split': f'split-q{number:04d},split-q{number:04d}', 'body_sha256': digest(expected(number, phase))"),
            ("'AliasMiddleware.php'):", "'AliasMiddleware.php', 'SplitMiddleware.php'):"),
            ("'app/AliasMiddleware.php', 'bootstrap/app.php'",
             "'app/AliasMiddleware.php', 'app/SplitMiddleware.php', 'bootstrap/SplitAccessor.php', 'bootstrap/app.php'"),
        ])


def installed(root):
    files = [root / 'composer.json']
    files += [p for name in ('src', 'bin') for p in (root / name).rglob('*') if p.is_file()]
    values = {str(p.relative_to(root)): digest(p) for p in files}
    require(len(values) == 134, 'Production inventory size')
    return hashlib.sha256(json.dumps(values, sort_keys=True, separators=(',', ':')).encode()).hexdigest()


def record(work):
    app = work / 'apps/elide'
    directory = app / '.elide'
    manifest = read(directory / 'manifest.json')
    decisions = [[row[k] for k in ('pass', 'status', 'symbol')] for row in manifest['diagnostics']]
    hashes = {key: digest(directory / key) for key in FILES}
    require(all(manifest['artifacts'][key] == value for key, value in hashes.items()), 'Manifest drift')
    require({key for key in manifest['artifacts'] if key.startswith('framework/')} == set(FILES[:2]),
            'Unexpected framework overlays')
    profile = {**{key: manifest[key] for key in EXPECTED}, 'config': digest(app / 'elide.php'),
               'decisions': [decision for decision in DECISIONS if decision in decisions],
               'artifacts': hashes, 'manifest': digest(directory / 'manifest.json'),
               'production': installed(app / 'vendor/0x15f/elide')}
    validate(profile)
    with (work / 'results/defaults.json').open('x') as stream:
        json.dump(profile, stream, indent=2)
        stream.write('\n')


def validate(profile):
    require(profile == {**EXPECTED, 'config': CONFIG, 'decisions': DECISIONS,
                        'artifacts': ARTIFACTS, 'manifest': profile['manifest'],
                        'production': PRODUCTION}, 'Defaults drift')
    require(re.fullmatch('[a-f0-9]{64}', profile['manifest']), 'Invalid manifest digest')


def verify(work):
    profile = read(work / 'results/defaults.json')
    validate(profile)
    compiled = read(work / 'results/compiled.json')
    require(all(compiled[Path(key).name] == profile['artifacts'][key] for key in FILES[-2:]),
            'Live source overlay differs from CLI build')
    require((work / 'results/commit').read_text().strip() == REVISION, 'Unexpected candidate revision')
    native, compiled = [{p['name']: p for p in read(work / 'apps' / arm / 'composer.lock')['packages']}
                        for arm in ('rawdog', 'elide')]
    require(set(compiled) == set(native) | {ELIDE, 'nikic/php-parser'} and ELIDE not in native
            and 'nikic/php-parser' not in native, 'Installed package inventory')
    require(all(native[name].get(key) == compiled[name].get(key)
                for name in native for key in ('source', 'version', 'dist')), 'Different shared packages')
    require(compiled[RAW]['version'].lstrip('v') == '0.1.0'
            and compiled[RAW]['dist']['reference'] == '610797b932b207f5347c78c2f6b03ebb03682345'
            and compiled[ELIDE]['version'] == VERSION and compiled[ELIDE]['dist']['reference'] == REVISION
            and compiled['laravel/framework']['version'].lstrip('v') == '13.46.0', 'Pinned package drift')
    sources = read(work / 'apps/source-manifest.json')
    for arm in ('rawdog', 'elide'):
        require(sources[arm]['bootstrap/SplitAccessor.php'] == digest(HERE / 'SplitAccessor.php.stub'),
                'Split trait source drift')
    parity = read(work / 'dependency-parity.json')
    require(parity['common_packages'] == len(native) and parity['arm_specific'] ==
            {'rawdog': [], 'elide': [ELIDE, 'nikic/php-parser']}, 'Unexpected parity record')
    with tempfile.TemporaryDirectory() as temp:
        protocol = Path(temp) / 'protocol'
        prepare(protocol)
        subprocess.run([sys.executable, '-B', protocol / 'lifecycle.py', 'verify', work], check=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mode', choices=('freeze', 'prepare', 'record', 'verify'))
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    work = args.work.resolve()
    if args.mode == 'freeze':
        freeze(work)
    elif args.mode == 'prepare':
        prepare(work / 'protocol')
    elif args.mode == 'record':
        record(work)
    else:
        verify(work)
