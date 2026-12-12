#!/usr/bin/env python3
"""Export a compact public result while retaining hashes of private raw evidence."""
import argparse
import hashlib
import json
import xml.etree.ElementTree as ET
from pathlib import Path

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('results', type=Path)
parser.add_argument('destination', type=Path)
args = parser.parse_args()
base = args.results.resolve().parent
report = json.loads(args.results.read_text())
report.setdefault('environment_policy', 'Earlier runner filtered COMPOSER/ELIDE/DB/REDIS/AWS variable prefixes but inherited other runtime variables and host HOME. Later runs use an allowlisted environment and ephemeral HOME. This earlier evidence is retained separately.')
report['raw_results_sha256'] = hashlib.sha256(args.results.read_bytes()).hexdigest()
report['public_export'] = 'Passing case details omitted; sorted test IDs hashed. Failed/error/skipped case details retained. Local paths replaced by named markers; raw evidence hashes refer to original bytes.'
roots = {str(base): '<RESULTS>', str(Path(__file__).resolve().parents[2]): '<ELIDE>'}
for run in report['runs']:
    junit = base / run['junit']
    if junit.exists():
        tree = ET.parse(junit)
        total = tree.getroot().find('testsuite')
        run['junit_case_node_count'] = len(tree.findall('.//testcase'))
        run['junit_aggregate'] = {key: int(total.get(key, '0')) for key in ['tests', 'assertions', 'errors', 'failures', 'skipped']}
        run['whole_class_skips'] = [suite.attrib for suite in tree.findall('.//testsuite') if int(suite.get('skipped', '0')) and not suite.findall('.//testcase')]
        for key in ['tests', 'errors', 'failures', 'skipped']:
            run[key] = run['junit_aggregate'][key]
    if 'activation' in run:
        roots[run['activation']['upstream_root']] = '<UPSTREAM>'
def normalized(value):
    if isinstance(value, str):
        for root, marker in sorted(roots.items(), key=lambda item: -len(item[0])):
            value = value.replace(root, marker)
    return value
for index in range(0, len(report['runs']), 2):
    native, overlay = report['runs'][index:index + 2]
    native_cases = {case['id']: case for case in native.get('case_results', [])}
    elide_cases = {case['id']: case for case in overlay.get('case_results', [])}
    def signature(case):
        return [{'kind': detail['kind'], 'type': detail.get('type'), 'message': normalized(detail.get('message')),
                 'semantic_text': normalized((detail.get('text') or '').split('\n\n')[0])} for detail in case.get('details', [])]
    comparison = overlay.setdefault('comparison_to_native', {})
    shared = comparison.get('shared_failure_or_error_ids', [])
    comparison['shared_failure_semantic_differences'] = [{'id': key, 'native': signature(native_cases[key]), 'elide': signature(elide_cases[key])} for key in shared if signature(native_cases[key]) != signature(elide_cases[key])]
    comparison['same_outcomes_for_every_test_id'] = native_cases.keys() == elide_cases.keys() and all(native_cases[key]['outcome'] == elide_cases[key]['outcome'] for key in native_cases)
    comparison['complete_process_evidence'] = all(not run['timed_out'] and 'activation' in run and 'tests' in run for run in [native, overlay])
    comparison['same_aggregate_counts_except_assertions'] = all(native['junit_aggregate'][key] == overlay['junit_aggregate'][key] for key in ['tests', 'errors', 'failures', 'skipped'])
    comparison['assertion_count_delta_elide_minus_native'] = overlay['junit_aggregate']['assertions'] - native['junit_aggregate']['assertions']
    comparison['same_whole_class_skip_names_and_counts'] = [(row['name'], row['tests'], row['skipped']) for row in native['whole_class_skips']] == [(row['name'], row['tests'], row['skipped']) for row in overlay['whole_class_skips']]
    comparison['semantic_comparison_scope'] = 'Failure/error kind, available JUnit type/message attributes and first text paragraph; full stack traces retained in nonpassing_cases. Only local path prefixes are replaced.'
for run in report['runs']:
    cases = run.pop('case_results', [])
    run['test_ids_sha256'] = hashlib.sha256(('\n'.join(sorted(case['id'] for case in cases)) + '\n').encode()).hexdigest()
    run['nonpassing_cases'] = [case for case in cases if case['outcome'] != 'passed']
    run['raw_evidence_sha256'] = {}
    for key in ['stdout', 'stderr', 'junit', 'activation_path']:
        path = base / run[key]
        if path.exists():
            run['raw_evidence_sha256'][key] = hashlib.sha256(path.read_bytes()).hexdigest()
    if 'activation' in run:
        roots[run['activation']['upstream_root']] = '<UPSTREAM>'
compile_evidence = base / 'artifact/compile-evidence.json'
if compile_evidence.exists():
    report['compile_evidence'] = json.loads(compile_evidence.read_text())
    report['compile_evidence_raw_sha256'] = hashlib.sha256(compile_evidence.read_bytes()).hexdigest()
# Longest first prevents a broader root from hiding a more specific path.
def redact(value):
    if isinstance(value, str):
        for root, marker in sorted(roots.items(), key=lambda item: -len(item[0])):
            value = value.replace(root, marker)
        return value
    if isinstance(value, list):
        return [redact(item) for item in value]
    if isinstance(value, dict):
        return {key: redact(item) for key, item in value.items()}
    return value
args.destination.parent.mkdir(parents=True, exist_ok=True)
args.destination.write_text(json.dumps(redact(report), indent=2) + '\n')
