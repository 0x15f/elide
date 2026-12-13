"""Supplemental Laravel 12 test-order diagnostic. Never alters the compatibility gates."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import subprocess
import xml.etree.ElementTree as ET

PIN = '13b943329224ce9908dc72fadf34c1d4f90c07b9'
ROUTING = 'Illuminate.Tests.Routing.'
PREVIOUS = 'Illuminate.Tests.Redis.RedisManagerExtensionTest'
MISSING = r'Target [Illuminate\Routing\Contracts\CallableDispatcher] is not instantiable.'
ORDERS = {
    'routing': ['routing'],
    'previous-first': ['previous', 'routing'],
    'previous-last': ['routing', 'previous'],
    'mixed-file-first': ['previous', 'routing'],
    'mixed-file-last': ['routing', 'previous'],
}


def digest(items):
    return hashlib.sha256(json.dumps(items).encode()).hexdigest()


def configure(framework, out, tools, name, order):
    config = ET.parse(framework / 'phpunit.xml.dist')
    config.getroot().set('bootstrap', str(tools / 'bootstrap.php'))
    config.getroot().set('cacheDirectory', str(out / 'phpunit-cache'))
    suites = config.getroot().find('testsuites')
    suites.clear()
    # PHPUnit can schedule directories ahead of files inside a single testsuite.
    mixed = name.startswith('mixed-')
    if mixed:
        suite = ET.SubElement(suites, 'testsuite', name=name)
    for target in order:
        if not mixed:
            suite = ET.SubElement(suites, 'testsuite', name=target)
        if target == 'previous':
            ET.SubElement(suite, 'file').text = str(framework / 'tests/Redis/RedisManagerExtensionTest.php')
        else:
            ET.SubElement(suite, 'directory', suffix='Test.php').text = str(framework / 'tests/Routing')
    path = out / (name + '.xml')
    config.write(path, encoding='utf-8', xml_declaration=True)
    return path


def summarize(tag, mode, code, junit, evidence):
    root = ET.parse(junit).getroot()
    suite = root.find('testsuite')
    cases = root.findall('.//testcase')
    routing = [case for case in cases if case.get('classname').startswith(ROUTING)]
    errors = [case for case in routing if case.find('error') is not None]
    activation = json.loads(evidence.read_text())
    row = dict(scenario=tag, mode=mode, exit=code, activated=activation['artifact_activated'],
               generated=activation['generated_definition_count'],
               previous_indices=[i for i, case in enumerate(cases) if case.get('classname') == PREVIOUS],
               routing=len(routing), assertions=int(suite.get('assertions')), errors=int(suite.get('errors')),
               skipped=int(suite.get('skipped')), failures=int(suite.get('failures')),
               missing_dispatcher=sum(MISSING in (case.find('error').text or '') for case in errors))
    for key, group in [('routing_ids', routing), ('error_ids', errors)]:
        row[key] = digest([case.get('classname') + '::' + case.get('name') for case in group])
    return row


def main(framework, out):
    tools = Path(__file__).resolve().parent
    out.mkdir(parents=True, exist_ok=False)
    home = out / 'home'
    home.mkdir(mode=0o700)
    env = {k: os.environ[k] for k in ('PATH', 'TMPDIR', 'TMP', 'TEMP', 'LANG', 'LC_ALL', 'TZ') if k in os.environ}
    env.update(HOME=str(home), USERPROFILE=str(home), AWS_EC2_METADATA_DISABLED='true',
               ELIDE_UPSTREAM_ROOT=str(framework), ELIDE_UPSTREAM_ARTIFACT=str(out / 'artifact'),
               ELIDE_UPSTREAM_INSTRUMENT='0')

    def run(name, command, **extra):
        with (out / (name+'.out')).open('xb') as stdout, (out / (name+'.err')).open('xb') as stderr:
            status = subprocess.run(command, cwd=framework, env={**env, **extra},
                                    stdout=stdout, stderr=stderr, timeout=120).returncode
        (out / (name+'.exit')).write_text(str(status))
        return status

    pin = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=framework, text=True).strip()
    if pin != PIN or subprocess.call(['git', 'diff', '--quiet', 'HEAD'], cwd=framework):
        raise ValueError('Expected clean pinned Laravel 12 checkout')
    if run('prepare', ['php', tools/'prepare.php', framework, out/'artifact']):
        raise RuntimeError('Overlay preparation failed')
    meta = json.loads((out/'artifact/compile-evidence.json').read_text())
    if meta['instrumentation_mode'] != 'none-production-overlay':
        raise ValueError('Expected uninstrumented overlays')
    report = {'upstream': pin, 'php': subprocess.check_output(['php', '-r', 'echo PHP_VERSION;'], text=True),
              'composer_lock_sha256': hashlib.sha256((framework/'composer.lock').read_bytes()).hexdigest(),
              'runs': []}
    for name, order in ORDERS.items():
        config = configure(framework, out, tools, name, order)
        for mode in ('native', 'elide'):
            tag = name+'-'+mode
            junit, proof = out/(tag+'.junit.xml'), out/(tag+'.activation.json')
            code = run(tag, ['php', framework/'vendor/bin/phpunit', '--configuration', config,
                             '--log-junit', junit, '--colors=never'],
                       ELIDE_UPSTREAM_MODE=mode, ELIDE_UPSTREAM_EVIDENCE=str(proof))
            row = summarize(name, mode, code, junit, proof)
            report['runs'].append(row)
            (out/'summary.json').write_text(json.dumps(report, indent=2)+'\n')
            print(tag, 'exit', code, 'routing', row['routing'], 'errors', row['errors'],
                  'previous indices', row['previous_indices'])


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('framework', type=Path)
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    main(args.framework.resolve(), args.output.resolve())
