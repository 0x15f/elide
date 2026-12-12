#!/usr/bin/env python3
"""Run identical, pinned upstream Laravel tests with native and Elide loaders.

Dependencies belong to --framework-root, never this repository's vendor tree.
Every attempt retains stdout, stderr, JUnit and activation evidence, including failures.
"""
import argparse
import datetime
import hashlib
import json
import os
import re
from pathlib import Path
import subprocess
import sys
import xml.etree.ElementTree as ET

from comparator import evaluate


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--framework-root', type=Path, required=True)
    parser.add_argument('--output-dir', type=Path, required=True)
    parser.add_argument('--php', default='php')
    parser.add_argument('--scope', choices=['selected', 'full'], default='selected')
    parser.add_argument('--expect-commit', help='Reject any upstream checkout other than this exact commit')
    parser.add_argument('--timeout', type=int, default=1800)
    parser.add_argument('--uninstrumented', action='store_true', help='Use production overlay bytes without invocation counters')
    parser.add_argument('--gate', choices=['strict', 'differential'], default='strict')
    args = parser.parse_args()
    framework = args.framework_root.resolve()
    output = args.output_dir.resolve()
    output.mkdir(parents=True, exist_ok=False)
    tools = Path(__file__).resolve().parent
    repo = tools.parent.parent
    env = {k: v for k, v in os.environ.items() if k in ['PATH', 'TMPDIR', 'TEMP', 'TMP', 'LANG', 'LC_ALL', 'SYSTEMROOT', 'WINDIR', 'TZ']}
    home = output / 'home'
    home.mkdir(mode=0o700)
    env.update({'HOME': str(home), 'USERPROFILE': str(home), 'AWS_EC2_METADATA_DISABLED': 'true'})
    # External services are opt-in only. Full runs retain resulting failures/skips.
    env.update({'ELIDE_UPSTREAM_ROOT': str(framework), 'ELIDE_UPSTREAM_ARTIFACT': str(output / 'artifact')})
    env['ELIDE_UPSTREAM_INSTRUMENT'] = '0' if args.uninstrumented else '1'
    report = {'schema_version': 1, 'scope': args.scope,
              'upstream_commit': subprocess.check_output(['git', '-C', str(framework), 'rev-parse', 'HEAD'], text=True).strip(),
              'elide_commit': subprocess.check_output(['git', '-C', str(repo), 'rev-parse', 'HEAD'], text=True).strip(),
              'upstream_tracked_diff': subprocess.check_output(['git', '-C', str(framework), 'diff', '--name-only'], text=True).splitlines(),
              'php': subprocess.check_output([args.php, '-r', 'echo PHP_VERSION," ",PHP_BINARY;'], text=True),
              'service_policy': 'No preexisting databases or external services configured; environment-dependent failures and skips retained.',
              'environment_policy': 'Allowlisted PATH/temp/locale/platform variables only, fresh empty HOME, AWS metadata disabled; no inherited application credentials or service configuration.',
              'runs': []}
    report['runner_files_sha256'] = {name: hashlib.sha256((tools / name).read_bytes()).hexdigest() for name in ['run.py', 'prepare.php', 'bootstrap.php', 'comparator.py']}
    report['instrumented'] = not args.uninstrumented
    report['comparison_roots'] = [[str(framework), '<UPSTREAM>'], [str(output), '<RESULTS>']]
    if args.expect_commit and report['upstream_commit'] != args.expect_commit:
        raise SystemExit('Upstream commit does not match --expect-commit')
    report['elide_source_sha256'] = {str(path.relative_to(repo)): hashlib.sha256(path.read_bytes()).hexdigest() for path in sorted((repo / 'src').rglob('*.php'))}
    lock = framework / 'composer.lock'
    report['dependency_lock_sha256'] = hashlib.sha256(lock.read_bytes()).hexdigest() if lock.exists() else None

    def execute(name, command, extra_env=None):
        started = datetime.datetime.now(datetime.timezone.utc).isoformat()
        timed_out = False
        with (output / (name + '.stdout.log')).open('w') as stdout, (output / (name + '.stderr.log')).open('w') as stderr:
            try:
                result = subprocess.run(command, cwd=framework, env=env | (extra_env or {}), stdout=stdout, stderr=stderr, timeout=args.timeout)
                code = result.returncode
            except subprocess.TimeoutExpired:
                code, timed_out = 124, True
        return {'command': command, 'exit_code': code, 'timed_out': timed_out,
                'started_at_utc': started, 'ended_at_utc': datetime.datetime.now(datetime.timezone.utc).isoformat(),
                'stdout': name + '.stdout.log', 'stderr': name + '.stderr.log'}

    report['prepare'] = execute('prepare', [args.php, str(tools / 'prepare.php'), str(framework), str(output / 'artifact')])
    report['artifact_evidence_valid'] = False
    manifest_path = output / 'artifact/.elide/manifest.json'
    compile_path = output / 'artifact/compile-evidence.json'
    if manifest_path.exists() and compile_path.exists():
        manifest = json.loads(manifest_path.read_text())
        compile_evidence = json.loads(compile_path.read_text())
        report['artifact_manifest_sha256'] = hashlib.sha256(manifest_path.read_bytes()).hexdigest()
        report['artifact_evidence_valid'] = compile_evidence['manifest_sha256'] == report['artifact_manifest_sha256'] and bool(manifest['artifacts']) and all((manifest_path.parent / name).is_file() and hashlib.sha256((manifest_path.parent / name).read_bytes()).hexdigest() == digest for name, digest in manifest['artifacts'].items())
    selected = ['Container', 'Pipeline', 'Routing', 'Validation', 'Support']
    suites = [('full', framework / 'tests')] if args.scope == 'full' else [(name.lower(), framework / 'tests' / name) for name in selected]
    for suite, directory in suites:
        # Preserve upstream extension/configuration, changing only test selection and bootstrap.
        config = ET.parse(framework / 'phpunit.xml.dist')
        config.getroot().set('bootstrap', str(tools / 'bootstrap.php'))
        config.getroot().set('cacheDirectory', str(output / 'phpunit-cache'))
        testsuites = config.getroot().find('testsuites')
        testsuites.clear()
        ts = ET.SubElement(testsuites, 'testsuite', {'name': suite})
        ET.SubElement(ts, 'directory', {'suffix': 'Test.php'}).text = str(directory)
        config_path = output / (suite + '.xml')
        config.write(config_path, encoding='utf-8', xml_declaration=True)
        for mode in ['native', 'elide']:
            name = suite + '-' + mode
            junit = output / (name + '.junit.xml')
            evidence = output / (name + '.activation.json')
            command = [args.php, str(framework / 'vendor/bin/phpunit'), '--configuration', str(config_path), '--log-junit', str(junit), '--colors=never']
            run = execute(name, command, {'ELIDE_UPSTREAM_MODE': mode, 'ELIDE_UPSTREAM_EVIDENCE': str(evidence)})
            run.update({'suite': suite, 'mode': mode, 'junit': junit.name, 'activation_path': evidence.name})
            run['activation_missing'] = not evidence.exists()
            log = (output / run['stdout']).read_text()
            run['phpunit_summary_lines'] = [line for line in log.splitlines() if re.search(r'(Tests:|OK \(|WARNINGS!|ERRORS!|FAILURES!)', line)]
            warnings = re.findall(r'Warnings: (\d+)', log)
            run['phpunit_reported_warnings'] = int(warnings[-1]) if warnings else 0
            if junit.exists():
                tree = ET.parse(junit)
                cases = tree.findall('.//testcase')
                run['junit_case_node_count'] = len(cases)
                total = tree.getroot().find('testsuite')
                run['junit_aggregate'] = {key: int(total.get(key, '0')) for key in ['tests', 'assertions', 'errors', 'failures', 'skipped']}
                run['whole_class_skips'] = [suite.attrib for suite in tree.findall('.//testsuite') if int(suite.get('skipped', '0')) and not suite.findall('.//testcase')]
                run['tests'] = len(cases)
                for key, tag in [('failures', 'failure'), ('errors', 'error'), ('skipped', 'skipped')]:
                    run[key] = sum(case.find(tag) is not None for case in cases)
                for key in ['tests', 'errors', 'failures', 'skipped']:
                    run[key] = run['junit_aggregate'][key]
                run['case_results'] = [{'id': case.get('classname', '') + '::' + case.get('name', ''),
                                        'outcome': next((tag for tag in ['error', 'failure', 'skipped'] if case.find(tag) is not None), 'passed'),
                                        'details': [{'kind': child.tag, 'type': child.get('type'), 'message': child.get('message'), 'text': child.text} for child in case if child.tag in ['error', 'failure', 'skipped']]}
                                       for case in cases]
            if evidence.exists():
                run['activation'] = json.loads(evidence.read_text())
            run['process_activation_evidence'] = [path.name for path in sorted(output.glob(evidence.name + '.pid-*.json'))]
            report['runs'].append(run)
            (output / 'results.json').write_text(json.dumps(report, indent=2) + '\n')
            print(name + ': exit ' + str(run['exit_code']), flush=True)
        baseline, overlay = report['runs'][-2:]
        native_cases = {case['id']: case for case in baseline.get('case_results', [])}
        elide_cases = {case['id']: case for case in overlay.get('case_results', [])}
        def failure_signature(case):
            def normalized(value):
                return value.replace(str(framework), '<UPSTREAM>').replace(str(output), '<RESULTS>') if isinstance(value, str) else value
            return [{'kind': detail['kind'], 'type': detail.get('type'), 'message': normalized(detail.get('message')),
                     'semantic_text': normalized((detail.get('text') or '').split('\n\n')[0])}
                    for detail in case.get('details', [])]
        shared = sorted(key for key, value in elide_cases.items() if value['outcome'] in ['error', 'failure'] and native_cases.get(key, {}).get('outcome') in ['error', 'failure'])
        overlay['comparison_to_native'] = {
            'same_test_ids': native_cases.keys() == elide_cases.keys(),
            'native_only_test_ids': sorted(native_cases.keys() - elide_cases.keys()),
            'elide_only_test_ids': sorted(elide_cases.keys() - native_cases.keys()),
            'new_failure_or_error_ids': sorted(key for key, value in elide_cases.items() if value['outcome'] in ['error', 'failure'] and native_cases.get(key, {}).get('outcome') not in ['error', 'failure']),
            'shared_failure_or_error_ids': shared,
            'shared_failure_semantic_differences': [{'id': key, 'native': failure_signature(native_cases[key]), 'elide': failure_signature(elide_cases[key])} for key in shared if failure_signature(native_cases[key]) != failure_signature(elide_cases[key])],
            'same_outcomes_for_every_test_id': native_cases.keys() == elide_cases.keys() and all(native_cases[key]['outcome'] == elide_cases[key]['outcome'] for key in native_cases),
            'complete_process_evidence': all(not run['timed_out'] and not run['activation_missing'] and 'tests' in run for run in [baseline, overlay]),
        }
    report['all_processes_passed'] = report['prepare']['exit_code'] == 0 and all(run['exit_code'] == 0 for run in report['runs'])
    report['claim_boundary'] = 'Upstream test compatibility only; generated execution requires positive invocation evidence. Native fallback passes do not establish optimized coverage.'
    report['gate'] = args.gate
    report['regression_gate'] = evaluate(report)
    report['selected_gate_passed'] = report['regression_gate']['differential_passed'] and (args.gate == 'differential' or report['all_processes_passed'])
    (output / 'results.json').write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps({'gate': args.gate, 'passed': report['selected_gate_passed'], **report['regression_gate']}, indent=2), flush=True)
    summary_path = os.environ.get('GITHUB_STEP_SUMMARY')
    if summary_path:
        with open(summary_path, 'a') as summary:
            summary.write('\n### Upstream ' + args.gate + ' compatibility gate\n\n')
            summary.write('Native upstream suite passed: **' + str(report['regression_gate']['native_suite_passed']) + '**. Baseline failures remain retained.\n\n')
            for row in report['regression_gate']['native_outcomes']:
                summary.write('- Native ' + json.dumps(row) + '\n')
            summary.write('\nDifferential passed: **' + str(report['regression_gate']['differential_passed']) + '**.\n')
    return 0 if report['selected_gate_passed'] else 1


if __name__ == '__main__':
    sys.exit(main())
