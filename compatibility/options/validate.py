"""Check the release recommendation against public options and exact installed evidence."""
import argparse
from collections import Counter
import hashlib
from itertools import combinations
import json
from pathlib import Path
import re
import subprocess
import sys
import tempfile

HERE = Path(__file__).resolve().parent
STOCK = 'framework.stock-helpers'
DATA = ['data.plain', 'data.native', 'data.scope']
DEFAULTS = ['container', 'facades']
ACTIVATION = {
    'methods': [STOCK], 'managers': ['facades'], 'graphs': [STOCK], 'attributes.noop': [STOCK],
    'macros': ['macros.static'], 'macros.static': ['macros'], 'db.raw': ['raw'],
    **{name: ['serializers'] for name in DATA},
}
POSITIVE = {'events': {'events:interfaces', 'events:queue-policy'}, 'jobs': {'jobs:traits'}}
SELECTORS = {
    'container': (r'constructor:App\ElideProbe\Root', 'di:fallback'),
    'methods': ('method:methodProbe', 'method:fallback'),
    'controllers': ('route:show', 'route:fallback'),
    'graphs': ('graph:succeeded', 'graph:fallback'),
    'facades': ('facade:value', 'facade:fallback'),
    'pipelines': ('pipeline:handle', 'pipeline:fallback'),
}
PROOF = {
    **{k: 'installed-selectors' for k in SELECTORS},
    **{k: 'installed-positive' for k in POSITIVE},
    **{k: 'installed-profile' for k in ('routes', 'validators', STOCK, 'graphs.stages', 'graphs.pure')},
    'controllers.lazy': 'installed-lazy',
    **{k: 'installed-defaults' for k in DEFAULTS},
}
COMPILE = {
    **{name: ['container'] for name in ('methods', 'graphs', 'resolution', 'attributes.noop')},
    'graphs.stages': ['graphs'], 'graphs.pure': ['graphs'],
}
CONFIGURE = {
    'rawdog.inline': ['raw'], 'controllers.lazy': ['controllers'], 'http.middleware': ['container'],
    'graphs.stages': [STOCK], 'graphs.pure': ['graphs.stages'], 'graphs.instances': ['graphs.pure'],
}


def check(valid, reason):
    if not valid:
        raise ValueError(reason)


def read(path):
    def unique(items):
        obj = dict(items)
        check(len(obj) == len(items), f'Duplicate JSON key in {path.name}')
        return obj
    return json.loads(path.read_bytes(), object_pairs_hook=unique)


def run(root, *args, payload=None):
    return subprocess.run(args, cwd=root, text=True, input=payload, check=True, stdout=subprocess.PIPE).stdout


def inventory(root, data):
    check(type(data['schema']) is int and data['schema'] == 2 and data['package'] == '0x15f/elide',
          'Unknown stability policy')
    check(data['profiles_certified_stable'] == [], 'This policy certifies no stable profile')
    scenario_index(root, data)
    config = (root / 'src/Configuration.php').read_text()
    allowed = {}
    for kind in ('pass', 'intrinsic'):
        matches = re.findall(r'in_array\(\$' + kind + r', (\[[^\]]+\]), true\)', config)
        check(len(matches) == 1, f'Cannot identify {kind} allowlist')
        for key in json.loads(matches[0].replace("'", '"')):
            check(key not in allowed, f'Duplicate public option {key}')
            allowed[key] = kind
    rows = {r['name']: r for r in data['features']}
    check(len(rows) == len(data['features']) and rows.keys() == allowed.keys(), 'Option inventory mismatch')
    check(data['exclusive_groups'] == [DATA], 'Data contracts must remain exclusive')
    scripts = {line.split()[1] for line in read(root / 'composer.json')['scripts']['test']
               if line.startswith('@php tests/')}
    for key, row in rows.items():
        check(row['kind'] == allowed[key] and row['default'] is (key in DEFAULTS), f'{key} default or kind')
        expected = 'stable-candidate' if key in DEFAULTS else 'experimental'
        check(row['recommendation'] == expected, f'{key} promotion needs separate review')
        check(row['proof'] == PROOF.get(key, 'repository'), f'{key} unsupported evidence claim')
        check(row['configuration_requires'] == CONFIGURE.get(key, []) and
              row['compiler_requires'] == COMPILE.get(key, []), f'{key} enforced prerequisites')
        check(row['activation_requires'] == ACTIVATION.get(key, []) and
              row['activation_any'] == {'serializers': DATA, 'raw': ['db.raw','rawdog.inline']}.get(key, []),
              f'{key} specialization requirements')
        for field in ('behavior','next_gate'):
            check(isinstance(row[field], str) and row[field].strip(), f'{key} missing {field}')
        path = (root / row['source']).resolve()
        check(path.is_relative_to(root / 'src') and path.is_file(), f'{key} source')
        check(row['tests'] and all(t in scripts and (root / t).is_file() for t in row['tests']),
              f'{key} missing reference in Composer test inventory')
    return rows


def probe(root, rows):
    """Exercise the minimal valid build and the negative cases for every hard dependency."""
    def closure(key):
        found = {key}
        for dep in CONFIGURE.get(key, []) + COMPILE.get(key, []):
            found.update(closure(dep))
        return found

    cases = []

    def case(names, expected):
        passes = sorted(n for n in names if rows[n]['kind'] == 'pass')
        intrinsics = sorted(names - set(passes))
        cases.append([passes, intrinsics, expected])

    for key in rows:
        names = closure(key)
        case(names, 'valid')
        for dep in CONFIGURE.get(key, []):
            case(names - {dep}, 'configuration')
        for dep in COMPILE.get(key, []):
            case(names - {dep}, 'compiler')
    for left, right in combinations(DATA, 2):
        case({left, right, 'serializers'}, 'configuration')

    php = r"""
require 'vendor/autoload.php';
$root = $argv[1];
$declared = new Elide\Configuration($root);
$init = Elide\Configuration::load($root);
$out = [];
foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as [$passes, $intrinsics]) {
    try {
        $config = new Elide\Configuration($root, passes: $passes, intrinsics: $intrinsics);
    } catch (InvalidArgumentException $e) {
        $out[] = 'configuration';
        continue;
    }
    try {
        (new Elide\Compiler\Compiler)->run($config, write: false);
        $out[] = 'valid';
    } catch (RuntimeException $e) {
        if (!str_contains($e->getMessage(), 'requires the')) {
            throw $e;
        }
        $out[] = 'compiler';
    }
}
echo json_encode([[$declared->passes, $declared->intrinsics], [$init->passes, $init->intrinsics], $out], JSON_THROW_ON_ERROR);
"""
    with tempfile.TemporaryDirectory(prefix='elide-stability-') as d:
        (Path(d) / 'app').mkdir()
        run(root, 'php', 'bin/elide', 'init', '--project=' + d)
        declared, generated, result = json.loads(run(root, 'php', '-r', php, d, payload=json.dumps(cases)))
    check(declared == generated == [DEFAULTS, []], 'Constructor and init defaults must match')
    check(len(result) == len(cases), 'Missing configuration checks')
    for c, observed in zip(cases, result):
        check(observed == c[2], f'Prerequisite drift {c} produced {observed}')
    return len(cases)


def scenario_index(root, data):
    index = data['release_scenarios']
    check(set(index) == {'commit', 'manifests'} and re.fullmatch('[0-9a-f]{40}', index['commit']),
          'Missing release scenario source identity')
    expected = {(r['php'], r['laravel']) for r in data['supported_pairs']}
    folders = {}
    runs = set()
    for row in index['manifests']:
        check(set(row) == {'php', 'laravel', 'path', 'sha256'}, 'Unexpected scenario fields')
        pair = (row['php'], row['laravel'])
        check(pair in expected and pair not in folders, 'Unexpected or duplicate runtime pair')
        check(re.fullmatch('[0-9a-f]{64}', row['sha256']), 'Bad manifest digest')
        rel = Path(row['path'])
        location = re.fullmatch(r'tools/stable/results/(ci[0-9]+)/([0-9]+\.[0-9]+)-([0-9]+)\.[0-9]+\.[0-9]+/manifest\.json',
                                row['path'])
        check(location and location.groups()[1:] == pair, 'Unexpected release manifest path or runtime')
        runs.add(location.group(1))
        path = root / rel
        check(path.resolve() == path and path.parent not in folders.values(), 'Aliased release manifest')
        folders[pair] = path.parent
    check(len(runs) == 1 and set(folders) == expected and len(folders) == len(data['supported_pairs']),
          'Incomplete or mixed scenario matrix')
    return folders


def release_scenarios(root, data, current, source):
    index = data['release_scenarios']
    folders = scenario_index(root, data)
    for row in index['manifests']:
        manifest = root / row['path']
        check(hashlib.sha256(manifest.read_bytes()).hexdigest() == row['sha256'], 'Release manifest digest')
        record = read(manifest)
        check(manifest.parent.name == record['runtime']['php'] + '-' + record['runtime']['framework'],
              'Runtime directory mismatch')
        check(record['commit'] == index['commit'] and record['runtime']['php'] == row['php']
              and record['runtime']['framework'].split('.')[0] == row['laravel'], 'Release source or pair mismatch')
        defaults = read(manifest.parent / 'defaults.json')
        check({'version': defaults['compiler'], 'format': defaults['format']} == current['compiler'],
              'Default profile compiler differs from the verified production source')
        check(defaults['passes'] == DEFAULTS and defaults['intrinsics'] == [], 'Unexpected default profile')
    run(root, 'git', '--no-replace-objects', 'diff', '--exit-code', source, index['commit'],
        '--', 'src', 'bin', 'composer.json')
    run(root, sys.executable, '-B', 'tools/stable/verify.py', '--published', '--matrix', '--commit',
        index['commit'], *folders.values())


def installed(root, data):
    current = json.loads(run(root, sys.executable, '-B', 'tools/installed-integration/validate_current_proof.py'))
    check(current['valid'] is True and current['status'] == 'current',
          'Exact-source evidence requires refresh')
    pointer = read(root / 'compatibility/current-proof.json')
    proof = pointer['proofs']['installed_extensions']
    release_scenarios(root, data, current, proof['source_commit'])
    matrix = read(root / proof['evidence'])
    pairs = [{'php': row['php'], 'laravel': row['framework_version'].split('.')[0]} for row in matrix['pairs']]
    check(pairs == data['supported_pairs'] == pointer['required_runtime_pairs'], 'Runtime matrix drift')
    for row in matrix['pairs']:
        report = read(root / row['report'])
        check(row['production_parity'] is True and row['diagnostic_parity'] is True, 'Installed parity')
        check(report['preparation']['production']['intrinsics'] == [STOCK, 'graphs.stages', 'graphs.pure'],
              'Installed profile changed')
        check(report['gates']['controllers_lazy']['passed'] is True and
              row['extensions']['cached-boot']['summary']['controllers_lazy_declaration_activation'] is True,
              'Missing controller ownership proof')
        for name, selectors in SELECTORS.items():
            evidence = row['feature_counters'][name]
            check((evidence['positive_selector'], evidence['fallback_selector']) == selectors and
                  evidence['eligible_count'] > 0 and evidence['fallback_count'] > 0, f'{name} missing counters')
        counts = row['extensions']['events-jobs']['summary']['actual_selector_counts']
        for name, targets in POSITIVE.items():
            check(all(counts.get(selector, 0) > 0 for selector in targets), f'{name} missing positive')
        check(row['extensions']['security']['summary']['behavior_equal'] is True, 'Security parity')
        artifacts = report['extensions']['security']['production_pair']['artifact_sha256']
        check({'framework/Validator.php', 'framework/ValidationRuleParser.php'} <= artifacts.keys(),
              'Installed validator artifacts missing')
        routes = {r['symbol']: r['status'] for r in report['preparation']['production']['diagnostics']
                  if r['pass'] == 'routes'}
        metadata = 'fallback' if row['framework_version'].startswith('12.') else 'compiled'
        check(routes == {
            r'Illuminate\Routing\Controller::callAction': 'compiled',
            r'Illuminate\Routing\ControllerDispatcher::dispatch': 'compiled',
            r'Illuminate\Routing\RouteSignatureParameters::fromAction': metadata,
            'controller-exclusion-attributes': metadata,
        }, 'Route metadata policy changed. Review per-pair decisions.')
    return {'compiler': current['compiler'], 'pairs': len(pairs), 'source_commit': proof['source_commit']}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root', type=Path, default=Path.cwd())
    parser.add_argument('--matrix', type=Path, default=HERE / 'stability.json')
    args = parser.parse_args()
    root = args.root.resolve()
    data = read(args.matrix)
    rows = inventory(root, data)
    checks = probe(root, rows)
    proof = installed(root, data)
    print(json.dumps({'options': len(rows), 'kinds': Counter(r['kind'] for r in rows.values()),
                      'profiles_certified_stable': [], 'config_probes': checks, **proof,
                      'recommendations': Counter(r['recommendation'] for r in rows.values()),
                      'proof': Counter(r['proof'] for r in rows.values())}, indent=2))
