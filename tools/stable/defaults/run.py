"""Exercise installed CLI defaults with the application from installed-integration."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess

HERE = Path(__file__).resolve().parent
MODES = ('native', 'production', 'preloaded', 'diagnostic')
EXPECTED_VALUES = {
    'direct': ['leaf', 'alpha'], 'cold': 'alpha', 'warm': 'alpha', 'swapped': 'beta',
    'unknown': 'fallback-beta', 'rebound': 'alpha', 'override': ['override', 'beta'],
    'recovery': ['leaf', 'beta'],
}
EXPECTED_EVENTS = [[event, [leaf, 'beta']] for leaf in ('override', 'leaf')
                   for event in ('resolving', 'after')]
EXPECTED_HITS = [
    'callbacks.skip', 'root.lookup', 'method.literal', 'root.cached', 'method.literal',
    'root.cached', 'method.literal', 'root.cached', 'method.dynamic', 'root.lookup',
    'method.literal', 'callbacks.dispatch', 'callbacks.dispatch',
]


REQUIRED = [
    ['container', 'fallback', 'namespace-helper-binding'],
    ['container-callbacks', 'compiled', r'Illuminate\Container\Container::fireResolvingCallbacks'],
    ['facade-roots', 'compiled', r'Illuminate\Support\Facades\Facade::getFacadeRoot'],
    ['facades', 'compiled', r'App\ElideProbe\ProbeFacade::value'],
]


def check(condition, reason):
    if not condition:
        raise ValueError(reason)


def digest(file):
    return hashlib.sha256(file.read_bytes()).hexdigest()


def snapshot(root):
    return {str(file.relative_to(root)): digest(file) for file in sorted(root.rglob('*')) if file.is_file()}


def instrument(relative, source):
    """Exact generated patterns only. Fail closed on duplicates or changed recipes."""
    if relative == 'framework/Container.php':
        needle = '{ return; }  $this->fireCallbackArray($object, $this->globalResolvingCallbacks);'
        check(source.count(needle) == 1 and '$__elideCallbackPolicies' in source, 'Callback selector drift')
        root = r'if ($abstract === \App\ElideProbe\Root::class)'
        hit = "$GLOBALS['defaultHits'][]"
        return source.replace(needle, "{ " + root + " { " + hit + " = 'callbacks.skip'; } return; } "
                              + root + " { " + hit + " = 'callbacks.dispatch'; } "
                              + "$this->fireCallbackArray($object, $this->globalResolvingCallbacks);")
    check(relative == 'framework/Facade.php', 'Unexpected selector target')
    selectors = (
        ("? static::$resolvedInstance['elide.probe'] : static::getFacadeRoot(),",
         "? {root.cached} : {root.lookup},",
         {"root.cached": "static::$resolvedInstance['elide.probe']", "root.lookup": 'static::getFacadeRoot()'}),
        ("'value' => $instance->value(...$args),", "'value' => {method.literal},",
         {'method.literal': '$instance->value(...$args)'}),
        ("default => $instance->{$method}(...$args),", "default => {method.dynamic},",
         {'method.dynamic': '$instance->{$method}(...$args)'}),
    )
    for needle, replacement, bodies in selectors:
        check(source.count(needle) == 1, 'Facade selector drift')
        for name, call in bodies.items():
            # Evaluate only the selected original expression, once, after recording the branch.
            replacement = replacement.replace('{' + name + '}', "[(($GLOBALS['defaultHits'][] = '"
                                              + name + "')), " + call + "][1]")
        source = source.replace(needle, replacement)
    return source


def diagnostic(production, directory, original):
    shutil.copytree(production, directory)
    check(snapshot(directory) == original, 'Diagnostic baseline drift')
    path = directory / 'manifest.json'
    manifest = json.loads(path.read_bytes())
    selectors = ('framework/Facade.php', 'framework/Container.php')
    for name in selectors:
        target = directory / name
        check(original[name] == manifest['artifacts'][name], 'Unexpected original selector hash')
        target.write_text(instrument(name, target.read_text()))
        manifest['artifacts'][name] = digest(target)
    path.write_text(json.dumps(manifest, indent=2) + '\n')
    derived = snapshot(directory)
    check(original.keys() == derived.keys() and
          {key for key in derived if original[key] != derived[key]} == {*selectors, 'manifest.json'},
          'Unapproved diagnostic changes')
    return derived


def validate(results, original, derived):
    check(set(results) == set(MODES), 'Missing probe')
    for mode, row in results.items():
        check(row['values'] == EXPECTED_VALUES and row['events'] == EXPECTED_EVENTS
              and row['namespace_pops'] == 3, 'Unexpected default behavior')
        check(row['hits'] == (EXPECTED_HITS if mode == 'diagnostic' else []), 'Unexpected branch trace')
        for key in ('Container', 'Facade'):
            if mode in ('production', 'diagnostic'):
                source = original if mode == 'production' else derived
                owner = {'origin': mode, 'sha256': source[f'framework/{key}.php']}
            else:
                owner = results['native']['owners'][key]
                check(owner['origin'] == 'native', 'Preloaded declarations must remain native')
            check(row['owners'][key] == owner, 'Wrong method origin')
        for key in ('php', 'framework'):
            check(row[key] == results['native'][key], 'Runtime drift')


def verify(report):
    fields = {
        'schema', 'status', 'config_sha256', 'compiler', 'format', 'php', 'laravel', 'passes',
        'intrinsics', 'required_decisions', 'production_manifest_sha256', 'diagnostic_manifest_sha256',
        'observations', 'probe_sha256', 'runner_sha256', 'overlay_sha256',
    }
    check(set(report) == fields and type(report['schema']) is int and report['schema'] == 1
          and report['status'] == 'pass', 'Unexpected default evidence')
    check(report['passes'] == ['container', 'facades'] and report['intrinsics'] == []
          and report['required_decisions'] == REQUIRED
          and report['config_sha256'] == '2f7fe0e4c8d0511bfc2900d0425f89317d1d2c2c3576b8c8ab7a902b639cce97',
          'Default profile drift')
    check(type(report['format']) is int and report['format'] > 0
          and re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+(?:-[a-z0-9.]+)?', report['compiler'])
          and re.fullmatch(r'8\.[56]\.\d+', report['php'])
          and report['laravel'] in ('12.77.0', '13.46.0'), 'Unexpected runtime')
    check(report['probe_sha256'] == digest(HERE / 'probe.php')
          and report['runner_sha256'] == digest(HERE / 'run.py'), 'Probe drift')
    overlays = report['overlay_sha256']
    check(set(overlays) == {'production', 'diagnostic'}
          and all(set(group) == {'framework/Container.php', 'framework/Facade.php'}
                  for group in overlays.values()), 'Overlay inventory drift')
    rows = report['observations']
    validate(rows, overlays['production'], overlays['diagnostic'])
    for row in rows.values():
        check(set(row) == {'values', 'events', 'namespace_pops', 'owners', 'hits', 'php', 'framework'}
              and type(row['namespace_pops']) is int
              and row['php'] == report['php'] and row['framework'] == report['laravel']
              and set(row['owners']) == {'Container', 'Facade'}
              and all(set(owner) == {'origin', 'sha256'} for owner in row['owners'].values()),
              'Runtime or observation schema drift')
    hashes = [report[k + '_manifest_sha256'] for k in ('production', 'diagnostic')]
    hashes += [o['sha256'] for mode in ('native', 'production', 'diagnostic')
               for o in rows[mode]['owners'].values()]
    check(len(set(hashes)) == len(hashes) and all(re.fullmatch('[a-f0-9]{64}', h) for h in hashes),
          'Missing or reused hashes')


def run(app, output):
    output.mkdir(parents=True, exist_ok=False, mode=0o700)
    production = app / '.elide'
    copy = app / '.elide-defaults-diagnostic'
    check(not any(p.exists() or p.is_symlink() for p in (app / 'elide.php', production, copy)),
          'Use an unconfigured disposable installed-integration application copy')

    def php(label, *args):
        with (output / (label + '.out')).open('xb') as out, (output / (label + '.err')).open('xb') as err:
            subprocess.run(['php', *args], cwd=app, check=True, stdout=out, stderr=err, timeout=45)
        check(not (output / (label + '.err')).read_bytes(), 'Unexpected PHP stderr')
        return (output / (label + '.out')).read_bytes()

    php('init', 'vendor/bin/elide', 'init')
    config = digest(app / 'elide.php')
    results = {'native': json.loads(php('native', HERE / 'probe.php', 'native'))}
    php('compile', 'vendor/bin/elide', 'compile', '--json')
    php('verify', 'vendor/bin/elide', 'verify', '--no-autoload')
    manifest = json.loads((production / 'manifest.json').read_bytes())
    check(manifest['passes'] == ['container', 'facades'] and manifest['intrinsics'] == []
          and manifest['sources'] == ['app'] and manifest['output'] == '.elide', 'Unexpected compiled profile')
    observed = {(d['pass'], d['status'], d['symbol']) for d in manifest['diagnostics']}
    check(set(map(tuple, REQUIRED)) <= observed, 'Required default decisions missing')
    original = snapshot(production)
    for mode in ('production', 'preloaded'):
        results[mode] = json.loads(php(mode, HERE / 'probe.php', mode))
        check(snapshot(production) == original, 'Production artifact drift')
    derived = diagnostic(production, copy, original)
    results['diagnostic'] = json.loads(php('diagnostic', HERE / 'probe.php', 'diagnostic'))
    check(snapshot(production) == original and snapshot(copy) == derived
          and digest(app / 'elide.php') == config, 'Artifact or configuration drift')
    summary = {
        'schema': 1, 'status': 'pass', 'config_sha256': config, 'compiler': manifest['compiler'],
        'php': results['native']['php'], 'laravel': results['native']['framework'],
        'overlay_sha256': {label: {name: files[name] for name in ('framework/Container.php', 'framework/Facade.php')}
                           for label, files in [('production', original), ('diagnostic', derived)]},
        'format': manifest['format'], 'passes': manifest['passes'], 'intrinsics': manifest['intrinsics'],
        'required_decisions': REQUIRED, 'production_manifest_sha256': original['manifest.json'],
        'diagnostic_manifest_sha256': derived['manifest.json'], 'observations': results,
        'probe_sha256': digest(HERE / 'probe.php'), 'runner_sha256': digest(HERE / 'run.py'),
    }
    verify(summary)
    (output / 'summary.json').write_text(json.dumps(summary, indent=2) + '\n')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('app', type=Path)
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    run(args.app.resolve(strict=True), args.output.resolve())
