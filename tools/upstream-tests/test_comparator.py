import copy
import unittest

from comparator import evaluate


def fixture():
    activation = {'artifact_manifest_sha256': 'abc', 'artifact_activated': True,
                  'generated_definition_count': 1, 'classes': {'Example': {'generated_definition_loaded': True}}, 'method_invocations': {'Example::method#entry': 1}, 'last_error': None}
    common = {'suite': 'full', 'exit_code': 1, 'timed_out': False,
              'junit_aggregate': {'tests': 2, 'assertions': 3, 'errors': 0, 'failures': 1, 'skipped': 0},
              'case_results': [{'id': 'a', 'outcome': 'passed'}, {'id': 'b', 'outcome': 'failure', 'details': [{'kind': 'failure', 'text': 'shared failure'}]}], 'activation': activation,
              'activation_missing': False, 'whole_class_skips': [], 'phpunit_reported_warnings': 0}
    native, elide = copy.deepcopy(common), copy.deepcopy(common)
    native['mode'], elide['mode'] = 'native', 'elide'
    elide['comparison_to_native'] = {'same_test_ids': True, 'same_outcomes_for_every_test_id': True,
                                     'complete_process_evidence': True, 'new_failure_or_error_ids': [], 'shared_failure_semantic_differences': []}
    return {'prepare': {'exit_code': 0, 'timed_out': False}, 'artifact_evidence_valid': True,
            'artifact_manifest_sha256': 'abc', 'runs': [native, elide]}


class ComparatorTests(unittest.TestCase):
    def test_shared_baseline_failure_is_retained_and_not_native_success(self):
        result = evaluate(fixture())
        self.assertTrue(result['differential_passed'])
        self.assertTrue(result['baseline_failures_retained'])
        self.assertFalse(result['native_suite_passed'])

    def test_incomplete_or_changed_evidence_cannot_pass(self):
        mutations = [
            lambda r: r['prepare'].update(exit_code=1),
            lambda r: r.update(artifact_evidence_valid=False),
            lambda r: r['runs'][1]['junit_aggregate'].update(tests=0),
            lambda r: r['runs'][1].update(case_results=[]),
            lambda r: r['runs'][1]['case_results'].pop(),
            lambda r: r['runs'][1]['case_results'][1].update(outcome='passed'),
            lambda r: r['runs'][1]['case_results'][1]['details'][0].update(text='changed failure'),
            lambda r: r['runs'][1].update(activation={}),
            lambda r: r['runs'][1].update(timed_out=True),
            lambda r: r['runs'][1].update(exit_code=255),
            lambda r: r['runs'][1]['activation'].update(last_error={'type': 1}),
            lambda r: r['runs'][1]['activation'].update(generated_definition_count=0),
            lambda r: r['runs'][1]['activation'].update(classes={}),
            lambda r: r['runs'][1]['activation'].update(method_invocations={}),
            lambda r: r['runs'][1]['activation'].update(artifact_manifest_sha256='wrong'),
            lambda r: r['runs'][1]['whole_class_skips'].append({'name': 'hidden', 'tests': '1', 'skipped': '1'}),
            lambda r: r['runs'][1]['comparison_to_native'].update(same_test_ids=False),
            lambda r: r['runs'][1]['comparison_to_native'].update(shared_failure_semantic_differences=[{'id': 'b'}]),
            lambda r: r['runs'][1]['comparison_to_native'].update(new_failure_or_error_ids=['a']),
            lambda r: r.update(runs=[]),
        ]
        for mutate in mutations:
            with self.subTest(mutation=mutate):
                report = fixture()
                mutate(report)
                self.assertFalse(evaluate(report)['differential_passed'])


if __name__ == '__main__':
    unittest.main()
