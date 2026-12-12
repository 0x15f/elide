"""Conservative regression gate for paired upstream test evidence."""

FATAL_ERRORS = {1, 4, 16, 64, 256, 4096}


def evaluate(report):
    reasons = []
    def semantic(case):
        def normalize(value):
            if isinstance(value, str):
                for root, marker in report.get('comparison_roots', []):
                    value = value.replace(root, marker)
            return value
        return [{'kind': detail['kind'], 'type': detail.get('type'), 'message': normalize(detail.get('message')),
                 'semantic_text': normalize((detail.get('text') or '').split('\n\n')[0])} for detail in case.get('details', [])]
    if report.get('prepare', {}).get('exit_code') != 0 or report.get('prepare', {}).get('timed_out'):
        reasons.append('Preparation did not complete successfully')
    if not report.get('artifact_evidence_valid'):
        reasons.append('Missing or inconsistent compiled artifact evidence')
    runs = report.get('runs', [])
    if not runs or len(runs) % 2:
        reasons.append('Missing native/Elide process pairs')
    for index in range(0, len(runs) - 1, 2):
        native, elide = runs[index:index + 2]
        label = native.get('suite', str(index))
        if native.get('mode') != 'native' or elide.get('mode') != 'elide' or native.get('suite') != elide.get('suite'):
            reasons.append(label + ': invalid pairing')
        for run in [native, elide]:
            if run.get('timed_out') or run.get('exit_code') not in [0, 1, 2]:
                reasons.append(label + ': timeout or abnormal process status')
            aggregate = run.get('junit_aggregate', {})
            if aggregate.get('tests', 0) <= 0 or not run.get('case_results'):
                reasons.append(label + ': missing or empty JUnit evidence')
            cases = run.get('case_results', [])
            whole_skips = sum(int(row['tests']) for row in run.get('whole_class_skips', []))
            if len(cases) + whole_skips != aggregate.get('tests') or len({case['id'] for case in cases}) != len(cases):
                reasons.append(label + ': incomplete or duplicated JUnit test IDs')
            for field, outcome in [('errors', 'error'), ('failures', 'failure'), ('skipped', 'skipped')]:
                count = sum(case.get('outcome') == outcome for case in cases) + (whole_skips if field == 'skipped' else 0)
                if count != aggregate.get(field):
                    reasons.append(label + ': JUnit outcome counts inconsistent')
            activation = run.get('activation', {})
            if not activation or run.get('activation_missing'):
                reasons.append(label + ': missing activation evidence')
            if (activation.get('last_error') or {}).get('type') in FATAL_ERRORS:
                reasons.append(label + ': fatal PHP error retained')
            if activation.get('artifact_manifest_sha256') != report.get('artifact_manifest_sha256'):
                reasons.append(label + ': artifact manifest identity mismatch')
        activation = elide.get('activation', {})
        if not activation.get('artifact_activated') or activation.get('generated_definition_count', 0) <= 0:
            reasons.append(label + ': no positive generated-overlay activation')
        if not any(row.get('generated_definition_loaded') for row in activation.get('classes', {}).values()):
            reasons.append(label + ': generated defining-file evidence missing')
        if report.get('instrumented', True) and not any(count > 0 for count in activation.get('method_invocations', {}).values()):
            reasons.append(label + ': instrumented generated method execution missing')
        a, b = native.get('junit_aggregate', {}), elide.get('junit_aggregate', {})
        if any(a.get(key) != b.get(key) for key in ['tests', 'errors', 'failures', 'skipped']):
            reasons.append(label + ': aggregate outcomes differ')
        if native.get('phpunit_reported_warnings') != elide.get('phpunit_reported_warnings'):
            reasons.append(label + ': warning counts differ')
        def skipped(run):
            return sorted((row['name'], row['tests'], row['skipped']) for row in run.get('whole_class_skips', []))
        if skipped(native) != skipped(elide):
            reasons.append(label + ': whole-class skips differ')
        comparison = elide.get('comparison_to_native', {})
        native_cases = {case['id']: case for case in native.get('case_results', [])}
        elide_cases = {case['id']: case for case in elide.get('case_results', [])}
        if native_cases.keys() != elide_cases.keys() or any(native_cases[key].get('outcome') != elide_cases[key].get('outcome') for key in native_cases.keys() & elide_cases.keys()):
            reasons.append(label + ': recomputed per-test outcomes differ')
        for key in native_cases.keys() & elide_cases.keys():
            if native_cases[key].get('outcome') in ['error', 'failure'] and semantic(native_cases[key]) != semantic(elide_cases[key]):
                reasons.append(label + ': recomputed shared failure semantics differ')
        if not comparison.get('same_test_ids') or not comparison.get('same_outcomes_for_every_test_id') or not comparison.get('complete_process_evidence'):
            reasons.append(label + ': incomplete or changed per-test evidence')
        if comparison.get('new_failure_or_error_ids') or comparison.get('shared_failure_semantic_differences'):
            reasons.append(label + ': new or changed failure semantics')
    baseline = [run for run in runs if run.get('mode') == 'native']
    return {'differential_passed': not reasons, 'reasons': reasons,
            'baseline_failures_retained': True,
            'native_suite_passed': bool(baseline) and all(run.get('exit_code') == 0 for run in baseline),
            'native_outcomes': [{'suite': run.get('suite'), 'exit_code': run.get('exit_code'), **run.get('junit_aggregate', {}), 'warnings': run.get('phpunit_reported_warnings')} for run in baseline],
            'meaning': 'Differential success means no detected regression against the retained native baseline; it does not turn native errors, failures, warnings or skips into a passing upstream suite.'}
