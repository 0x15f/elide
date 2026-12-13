"""Adapt the original paired HTTP protocol to the alpha.5 CLI defaults in a temporary copy."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import zipfile

HERE = Path(__file__).resolve().parent
OCTANE = HERE.parent
REVISION = '73d29254a70fe9063c3bcdd772ab6a70eb878c49'
VERSION = '0.1.0-alpha.5'
PRODUCTION = '2de95ff119cea2ec2fc3c2cc0cff4cdd1d4ec040b5db3bb35e0b01bbfa30f184'
ORIGINAL = '515c741101df81dfba1a55578bf3e3af537a3ea207569f0314a5112f46f0d05f'
FILES = ('run.py', 'client.py', 'run_arm.py', 'analyze.py', 'ownership.py', 'setup.sh', 'start.sh', 'Dockerfile.runtime')
SOURCES = {
    'dispatch': ('facade', 'Support/Facades/Facade.php'),
    'root': ('facade', 'Support/Facades/Facade.php'),
    'resolve': ('container', 'Container/Container.php'),
    'callbacks': ('container', 'Container/Container.php'),
}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def read(path):
    return json.loads(path.read_bytes())


def inventory(files):
    return digest(json.dumps(files, sort_keys=True, separators=(',', ':')).encode())


def edit(path, replacements):
    text = path.read_text()
    for before, after in replacements:
        require(text.count(before) == 1, f'Protocol drift in {path.name}')
        text = text.replace(before, after)
    path.write_text(text)


def targets():
    return {name: {'native': (owner, 'vendor/laravel/framework/src/Illuminate/' + path),
                   'compiled': (owner, '.elide/framework/' + Path(path).name)}
            for name, (owner, path) in SOURCES.items()}


def prepare(protocol):
    paths = [OCTANE / name for name in FILES] + list((OCTANE / 'fixture').rglob('*'))
    inputs = {str(p.relative_to(OCTANE)): digest(p.read_bytes()) for p in paths
              if p.is_file() and '__pycache__' not in p.parts}
    require(inventory(inputs) == ORIGINAL, 'Original protocol drift')
    protocol.mkdir()
    for name in inputs:
        (protocol / name).parent.mkdir(exist_ok=True, parents=True)
        shutil.copyfile(OCTANE / name, protocol / name)
    edit(protocol / 'fixture/prepare.py', [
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
    # Replace only the post-timer reflection targets. Ownership checks must pass in every worker.
    php = protocol / 'fixture/ownership.php'
    text = php.read_text()
    edit(php, [
        (text[text.index('use Illuminate'):text.index('use ReflectionMethod')],
         'use Illuminate\\Container\\Container;\nuse Illuminate\\Support\\Facades\\Facade;\n'),
        (text[text.index("    'attribute'"):text.index('] as $name')],
         """    'dispatch' => [Facade::class, '__callStatic'],
    'root' => [Facade::class, 'getFacadeRoot'],
    'resolve' => [Container::class, 'resolve'],
    'callbacks' => [Container::class, 'fireResolvingCallbacks'],
"""),
        (text[text.index("        Article::class"):text.index("        default =>")],
         "        Facade::class => 'facade',\n        Container::class => 'container',\n"),
    ])
    verifier = protocol / 'ownership.py'
    text = verifier.read_text()
    edit(verifier, [
        (text[text.index('SDK ='):text.index('def digest')], f'SOURCES = {targets()!r}\n\n\n'),
        ('    return result', """    if set(result.values()) != {'native' if arm == 'rawdog' else 'compiled'}:
        raise ValueError('Incorrect live worker ownership')
    return result"""),
    ])


def freeze(work):
    archive = work / 'elide-candidate.zip'
    with zipfile.ZipFile(archive) as source:
        require(source.comment == REVISION.encode(), 'Wrong archive revision')
        files = {p: digest(source.read(p)) for p in source.namelist()
                 if (p.startswith(('src/', 'bin/')) or p == 'composer.json') and not p.endswith('/')}
    require(len(files) == 134 and inventory(files) == PRODUCTION, 'Wrong source inventory')
    prepare(work / 'protocol')
    (work / 'results/commit').write_text(REVISION + '\n')
    (work / 'results/archive.sha256').write_text(digest(archive.read_bytes()) + '\n')


ELIDE = '0x15f/elide'
RAW = '0x15f/rawdog'
ARTIFACTS = {
    'framework/Container.php': 'f2d1e7c46e768d263995b331483d08a7fa86ead85f5568d2a245df785803d261',
    'framework/Facade.php': 'b99d862ab6cd2a1ccd468f367af6818e6d2db4c60900df822604b53ee9d5a168',
    'source/app/Workload.php': 'a9d54842e4273641df10059f556f66529b7fc064a7d83c9567d524faa4c9ddf3',
}
NATIVE = {
    'Container.php': 'f9d84127dfb36836a5b54c6c1620f12cfb8a794e516e3c2b2f9c06999c9c359f',
    'Facade.php': '78d802832873c4b6b23e6c720914a03db720e95277b65afcaa571bdef543ba43',
}
SETTINGS = {'compiler': VERSION, 'format': 97, 'passes': ['container', 'facades'],
            'intrinsics': [], 'sources': ['app'], 'output': '.elide'}
PROFILE = {
    **SETTINGS, 'production': PRODUCTION, 'artifacts': ARTIFACTS,
    'config': '2f7fe0e4c8d0511bfc2900d0425f89317d1d2c2c3576b8c8ab7a902b639cce97',
    'decisions': [
        ['container', 'fallback', 'namespace-helper-binding'],
        ['container-callbacks', 'compiled', r'Illuminate\Container\Container::fireResolvingCallbacks'],
        ['facade-roots', 'compiled', r'Illuminate\Support\Facades\Facade::getFacadeRoot'],
        ['facades', 'compiled', r'Illuminate\Support\Facades\DB::table'],
    ],
}


def record(work):
    app = work / 'apps/elide'
    package = app / 'vendor/0x15f/elide'
    production = {str(p.relative_to(package)): digest(p.read_bytes()) for p in package.rglob('*')
                  if p.is_file() and (p.relative_to(package).parts[0] in ('src', 'bin') or p == package / 'composer.json')}
    directory = app / '.elide'
    manifest = read(directory / 'manifest.json')
    artifacts = {name: digest((directory / name).read_bytes()) for name in manifest['artifacts']
                 if name.startswith('framework/') or name == 'source/app/Workload.php'}
    require(all(manifest['artifacts'][key] == value for key, value in artifacts.items()), 'Manifest drift')
    decisions = [[row[k] for k in ('pass', 'status', 'symbol')] for row in manifest['diagnostics']
                 if row['pass'] in ('container', 'container-callbacks', 'facade-roots', 'facades')]
    profile = {**{key: manifest[key] for key in SETTINGS}, 'production': inventory(production),
               'config': digest((app / 'elide.php').read_bytes()), 'artifacts': artifacts, 'decisions': decisions}
    require(profile == PROFILE, 'Expected installed CLI defaults and native constructor fallback')
    with (work / 'results/defaults.json').open('x') as stream:
        json.dump(profile, stream, indent=2)
        stream.write('\n')


def check_packages(work, protocol):
    results = work / 'results'
    parity = read(work / 'dependency-parity.json')
    require((results / 'commit').read_text().strip() == REVISION == parity['candidate_commit'], 'Candidate mismatch')
    require((results / 'archive.sha256').read_text().strip() == parity['archive_sha256'], 'Archive mismatch')
    require(read(results / 'defaults.json') == PROFILE, 'Unexpected compiled profile')
    require(parity['status'] == 'EXACT-SHARED-DEPENDENCY-PARITY' and parity['common_packages'] == 78 and
            parity['arm_specific'] == {'rawdog': [], 'elide': [ELIDE, 'nikic/php-parser']}, 'Unexpected parity')
    sources = read(work / 'apps/source-manifest.json')
    locks = {}
    for arm in ('rawdog', 'elide'):
        path = work / 'apps' / arm / 'composer.lock'
        require(parity['locks'][arm] == digest(path.read_bytes()), 'Lock drift')
        packages = read(path)['packages']
        locks[arm] = {p['name']: p for p in packages}
        require(len(locks[arm]) == len(packages), 'Duplicate package')
        for key, fixture in [('app/Workload.php', 'Workload.php'), ('app/Models.php', 'Models.php'),
                             ('bootstrap/app.php', 'bootstrap.php'), ('bootstrap/ownership.php', 'ownership.php')]:
            require(sources[arm][key] == digest((protocol / 'fixture' / fixture).read_bytes()), 'Source drift')
    require({key for key in sources['elide'] if sources['elide'][key] != sources['rawdog'][key]} == {'composer.json'}
            and sources['elide'].keys() == sources['rawdog'].keys(), 'Different application sources')
    native, compiled = locks['rawdog'], locks['elide']
    require(len(native) == 78 and set(compiled) == set(native) | {ELIDE, 'nikic/php-parser'}
            and not {ELIDE, 'nikic/php-parser'} & set(native), 'Unexpected package inventory')
    require(all(native[name].get(k) == compiled[name].get(k) for name in native for k in ('dist', 'version', 'source')),
            'Different shared dependencies')
    require(compiled[ELIDE]['version'] == VERSION and compiled[ELIDE]['dist']['reference'] == REVISION
            and native[RAW]['version'].lstrip('v') == '0.1.0'
            and native[RAW]['dist']['reference'] == '610797b932b207f5347c78c2f6b03ebb03682345'
            and native['laravel/framework']['version'].lstrip('v') == '13.46.0', 'Pinned package drift')


def check_owner(folder, arm):
    health = read(folder / 'health.json')
    result = read(folder / 'result.json')
    kind = 'native' if arm == 'rawdog' else 'compiled'
    methods = {}
    for name, choices in targets().items():
        owner, path = choices[kind]
        filename = Path(path).name
        checksum = NATIVE[filename] if kind == 'native' else ARTIFACTS['framework/' + filename]
        methods[name] = {'owner': owner, 'location': digest(path.encode()), 'sha256': checksum}
    worker = {'generation': result['generation'], 'pid': health['pid'], 'count': 5256, 'methods': methods}
    expected = {'worker': worker, 'verified_sources': dict.fromkeys(methods, kind)}
    require(read(folder / 'ownership.json') == expected, 'Post-timer worker or method ownership mismatch')


def verify(work):
    results = work / 'results'
    with tempfile.TemporaryDirectory() as temp:
        protocol = Path(temp) / 'protocol'
        prepare(protocol)
        check_packages(work, protocol)
        observed = json.loads(subprocess.check_output([sys.executable, '-B', protocol / 'analyze.py', results]))
        require(read(results / 'summary.json') == observed, 'Timing summary changed')
    require(observed['workload_sha256'] == {'rawdog': digest((OCTANE / 'fixture/Workload.php').read_bytes()),
                                           'elide': ARTIFACTS['source/app/Workload.php']}, 'Different workload')
    for pair in range(20):
        for arm in ('rawdog', 'elide'):
            check_owner(results / f'{pair:02}-{arm}', arm)
    print(json.dumps(observed, indent=2))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mode', choices=('freeze', 'record', 'verify'))
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    {'freeze': freeze, 'record': record, 'verify': verify}[args.mode](args.work.resolve())
