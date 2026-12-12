"""Release-policy mutations and immutable Git evidence boundaries (no PHP)."""
from __future__ import annotations
import copy
import json
import hashlib
import gzip
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

import evidence_source
import validate_current_proof as current


class HistoricalSourceTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.git('init', '-q')
        self.git('config', 'user.name', 'Public test fixture')
        self.git('config', 'user.email', 'fixture@example.invalid')
        self.write('composer.json', '{}')
        self.write('src/Compiler/Compiler.php', "<?php public const VERSION = '0.1.0-alpha.3'; public const FORMAT = 83;")
        self.write('bin/elide', '<?php // executable')
        self.git('add', '.')
        self.git('commit', '-qm', 'Synthetic public fixture')
        self.commit = self.git('rev-parse', 'HEAD').strip()

    def git(self, *args):
        return subprocess.check_output(['git', '-c', 'core.hooksPath=/dev/null', '-C', str(self.root), *args], text=True)

    def write(self, name, content):
        path = self.root / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content)

    def test_history_uses_commit_bytes_after_worktree_changes(self):
        original = evidence_source.source_inventory(self.root, self.commit)
        self.write('src/Compiler/Compiler.php', 'different current bytes')
        self.assertEqual(evidence_source.source_inventory(self.root, self.commit), original)
        self.assertEqual(evidence_source.compiler_header(self.root, self.commit), {'version': '0.1.0-alpha.3', 'format': 83})

    def test_current_production_addition_deletion_version_and_format_are_stale(self):
        compiler = self.root / 'src/Compiler/Compiler.php'
        original = compiler.read_text()
        changes = [('add', None), ('delete', None), ('version', original.replace('alpha.3', 'alpha.4')),
                   ('format', original.replace('83', '84'))]
        for kind, text in changes:
            with self.subTest(kind=kind):
                compiler.write_text(original)
                added = self.root / 'src/New.php'
                if added.exists(): added.unlink()
                if kind == 'add': added.write_text('<?php // new production file')
                elif kind == 'delete': compiler.unlink()
                else: compiler.write_text(text)
                with self.assertRaisesRegex(ValueError, 'stale'):
                    current.exact_source(self.root, self.commit, current.current_inventory(self.root), 'fixture')

    def test_nonproduction_metadata_can_advance_without_invalidating_source(self):
        self.write('docs/proof.json', '{}')
        current.exact_source(self.root, self.commit, current.current_inventory(self.root), 'fixture')

    def test_symbolic_tree_blob_and_missing_commit_identities_are_rejected(self):
        for identity in ['HEAD', self.git('rev-parse', 'HEAD^{tree}').strip(),
                         self.git('rev-parse', 'HEAD:composer.json').strip(), '0' * 40]:
            with self.subTest(identity=identity), self.assertRaises(ValueError):
                evidence_source.source_inventory(self.root, identity)

    def test_git_replace_cannot_substitute_production_source(self):
        self.write('src/Compiler/Compiler.php', 'replacement bytes')
        self.git('add', '.')
        self.git('commit', '-qm', 'Replacement fixture')
        replacement = self.git('rev-parse', 'HEAD').strip()
        self.git('replace', self.commit, replacement)
        evidence_source.source_blobs.cache_clear()
        self.assertEqual(evidence_source.compiler_header(self.root, self.commit)['format'], 83)


def lazy_result():
    positive = {yes: 1 for yes, _ in current.SELECTORS.values()}
    fallback = {no: 1 for _, no in current.SELECTORS.values()}
    families = list(current.FEATURE_ALIASES.values())
    result = {"runs": {"native": {"behavior": {"fixture": True}}}, "gates": {
        "production_pair": {"production_artifact_sha256": {"ControllerDispatcher.php": "controller"}},
        "controllers_lazy": {"passed": True, "status": "passed", "intrinsic": "controllers.lazy",
            "independent_native": True, "full_controller_source_unchanged": True,
            "baseline_artifacts_unchanged": True, "normal_verified": True,
            "production_pair": {"passed": True, "behavior_parity": True, "untouched_artifact": True},
            "diagnostic_pair": {"passed": True, "behavior_parity": True,
                "positive_generated_paths": families, "guarded_fallback_paths": families},
            "positive_counts": positive, "fallback_counts": fallback,
            "production_artifact_sha256": {"ControllerDispatcher.php": "controller"}, "visibility": {}}},
        "controllers_lazy": {"baseline_artifacts_unchanged": True, "runs": {
            "native": {"behavior": {"fixture": True}, "evidence": {"counters": {"eligible": {}, "fallback": {}}}}}}}
    for mode in ("lazy-production", "lazy-instrumented"):
        visibility = {"after_activation": {"definitions": False, "dispatcher": False},
            "before_first_resolution": {"definitions": False, "dispatcher": False},
            "after_first_resolution": {"definitions": True, "dispatcher": True},
            "first_dispatcher_file": "<APP>/.elide-"+mode+"/ControllerDispatcher.php",
            "first_definitions_file": "<APP>/.elide-"+mode+"/ControllerDispatcher.php",
            "bound_class": "Elide\\Generated\\ControllerDispatcher", "application_class": "Elide\\Generated\\Application",
            "application_file": "<APP>/.elide-"+mode+"/Application.php", "intrinsics": ["controllers.lazy"], "normal_verified": True}
        result["gates"]["controllers_lazy"]["visibility"][mode] = visibility
        result["controllers_lazy"]["runs"][mode] = {"behavior": {"fixture": True}, "evidence": {
            "controllers_lazy": {k:v for k,v in visibility.items() if k not in ("application_class", "application_file")},
            "counters": {"eligible": positive if mode == "lazy-instrumented" else {},
                         "fallback": fallback if mode == "lazy-instrumented" else {}}}}
    result['requested_pair'] = {'php':'8.5', 'framework':'13.46.0'}
    result['commands'] = [{'label':label, 'exit_code':0, 'timed_out':False} for label in
        ('lazy-probe-native','prepare-lazy-production','prepare-lazy-instrumented','lazy-instrument',
         'verify-lazy-production','verify-lazy-instrumented','probe-lazy-production','probe-lazy-instrumented')]
    for mode, run in result['controllers_lazy']['runs'].items():
        evidence = run['evidence']
        evidence.update(mode=mode, php_version='8.5.13', framework_version='13.46.0',
            installed_elide_file='<APP>/vendor/0x15f/elide/src/Compiler/Compiler.php')
        if mode != 'native':
            artifact = '<APP>/.elide-'+mode
            evidence['artifact_dir'] = artifact
            evidence['classes'] = {name:{'generated':True,'file':artifact+'/'+filename} for name,filename in
                {'Elide\\Generated\\Application':'Application.php','Illuminate\\Pipeline\\Pipeline':'framework/Pipeline.php',
                 'Illuminate\\Support\\Facades\\Facade':'framework/Facade.php','Elide\\Generated\\ControllerDispatcher':'ControllerDispatcher.php'}.items()}
    return result


class LazyReleaseBoundaryTests(unittest.TestCase):
    def setUp(self):
        self.result = lazy_result()

    def test_complete_cold_first_use_evidence_is_accepted(self):
        current.lazy_gate(self.result)

    def test_native_and_production_counter_contamination_is_rejected(self):
        for mode in ('native', 'lazy-production'):
            with self.subTest(mode=mode):
                result = lazy_result()
                result['controllers_lazy']['runs'][mode]['evidence']['counters']['eligible'] = {'diagnostic':1}
                with self.assertRaises(ValueError): current.lazy_gate(result)

    def test_lazy_runtime_and_installed_ownership_mutations_are_rejected(self):
        for change in ({'php_version':'8.4.0'}, {'framework_version':'12.77.0'},
                       {'installed_elide_file':'<REPO>/src/Compiler/Compiler.php'}, {'artifact_dir':'<APP>/wrong'}):
            with self.subTest(change=change):
                result = lazy_result()
                result['controllers_lazy']['runs']['lazy-production']['evidence'].update(change)
                with self.assertRaises(ValueError): current.lazy_gate(result)

    def test_generated_class_cannot_point_at_vendor_or_another_artifact(self):
        self.result['controllers_lazy']['runs']['lazy-production']['evidence']['classes']['Elide\\Generated\\Application']['file'] = '<APP>/vendor/Application.php'
        with self.assertRaises(ValueError): current.lazy_gate(self.result)

    def test_lazy_command_must_be_unique_successful_and_complete(self):
        for mutation in ('missing','duplicate','failed','timeout','boolean_exit'):
            with self.subTest(mutation=mutation):
                result = lazy_result()
                if mutation == 'missing': result['commands'].pop()
                elif mutation == 'duplicate': result['commands'].append(copy.deepcopy(result['commands'][0]))
                elif mutation == 'failed': result['commands'][0]['exit_code'] = 1
                elif mutation == 'boolean_exit': result['commands'][0]['exit_code'] = False
                else: result['commands'][0]['timed_out'] = True
                with self.assertRaises(ValueError): current.lazy_gate(result)

    def test_eager_declaration_cannot_claim_cold_activation(self):
        self.result["gates"]["controllers_lazy"]["visibility"]["lazy-production"]["after_activation"]["definitions"] = True
        with self.assertRaises(ValueError): current.lazy_gate(self.result)

    def test_behavior_difference_cannot_be_hidden_by_passed_flags(self):
        self.result["controllers_lazy"]["runs"]["lazy-production"]["behavior"] = {"different": True}
        with self.assertRaises(ValueError): current.lazy_gate(self.result)

    def test_fallback_counts_must_come_from_actual_diagnostic_run(self):
        self.result["controllers_lazy"]["runs"]["lazy-instrumented"]["evidence"]["counters"]["fallback"] = {}
        with self.assertRaises(ValueError): current.lazy_gate(self.result)


class CurrentBundleTests(HistoricalSourceTests):
    """Policy-level fixture; installed evidence internals are tested independently."""
    def setUp(self):
        super().setUp()
        self.pointer = {"format": 1, "status": "current", "required_runtime_pairs": [{"php":"8.5","laravel":"12"},{"php":"8.5","laravel":"13"},{"php":"8.6","laravel":"13"}], "required_installed_features": ["controllers.lazy"], "proofs": {}}
        ci = {"headSha": self.commit, "conclusion": "success", "status": "completed",
              "name": "Tests", "workflowName": "Tests", "event": "push", "headBranch": "main",
              "repository": {"full_name":"0x15f/elide"}, "head_repository": {"full_name":"0x15f/elide"},
              "path":".github/workflows/tests.yml", "head_sha":self.commit, "jobs": [{"name": n, "conclusion": "success"} for n in current.RUNTIME_JOBS]}
        self.pointer["proofs"]["repository_ci"] = self.save("ci.json", ci) | {"source_commit": self.commit}
        self.pointer["proofs"]["installed_extensions"] = self.save("installed.json", {"source_commit": self.commit, "pairs": []}) | {"source_commit": self.commit}
        self.pointer["proofs"]["upstream"] = {"source_commit": self.commit, "reports": []}
        for php, laravel in sorted(current.UPSTREAM_PAIRS):
            for scope, instrumented in (("full", True), ("selected", False)):
                suites = ["full"] if scope == "full" else ["container", "pipeline", "routing", "validation", "support"]
                runs = []
                for suite in suites:
                    runs.append({"suite": suite, "mode": "native", "test_ids_sha256": "ids", "timed_out": False})
                    runs.append({"suite": suite, "mode": "elide", "test_ids_sha256": "ids", "timed_out": False,
                        "activation": {"artifact_activated": True}, "comparison_to_native": {
                            **{key: True for key in ("same_test_ids", "same_outcomes_for_every_test_id", "complete_process_evidence", "same_aggregate_counts_except_assertions", "same_whole_class_skip_names_and_counts")},
                            "new_failure_or_error_ids": [], "shared_failure_semantic_differences": []}})
                result = {"elide_commit": self.commit, "scope": scope, "instrumented": instrumented,
                    "php": php+".0", "upstream_tracked_diff": [], "elide_source_sha256": {
                        p:h for p,h in evidence_source.source_inventory(self.root, self.commit).items() if p.startswith("src/") and p.endswith(".php")},
                    "ci_provenance": {"head_sha": self.commit, "job_conclusion": "success", "framework_version": laravel+".1.0"},
                    "regression_gate": {"differential_passed": True}, "runs": runs}
                result['artifact_manifest_sha256'] = 'manifest'
                result['upstream_commit'] = 'upstream'
                raw = copy.deepcopy(result)
                raw.update(prepare={'exit_code':0, 'timed_out':False}, artifact_evidence_valid=True)
                retained = {}
                prefix = php+'-'+laravel+'-'+scope+'/'
                for raw_run, exported in zip(raw['runs'], result['runs']):
                    exported['exit_code'] = raw_run['exit_code'] = 0
                    exported['junit_aggregate'] = {'tests':1,'assertions':1,'errors':0,'failures':0,'skipped':0}
                    exported['test_ids_sha256'] = hashlib.sha256(b'Fixture::test_example\n').hexdigest()
                    exported['raw_evidence_sha256'] = {}
                    if raw_run['mode'] == 'elide':
                        raw_run['comparison_to_native'] = copy.deepcopy(exported['comparison_to_native'])
                    for key in ('stdout','stderr','junit','activation_path'):
                        name = raw_run['mode']+'-'+raw_run['suite']+'-'+key
                        raw_run[key] = name
                        activation = {'artifact_manifest_sha256':'manifest', 'artifact_activated':raw_run['mode']=='elide',
                            'generated_definition_count':1, 'classes':{'Fixture':{'generated_definition_loaded':True}}, 'method_invocations':{'fixture':1}}
                        content = ('<testsuites><testsuite tests="1" assertions="1" errors="0" failures="0" skipped="0"><testcase classname="Fixture" name="test_example"/></testsuite></testsuites>'
                                   if key == 'junit' else json.dumps(activation) if key == 'activation_path' else '')
                        self.write(prefix+name, content)
                        descriptor = self.retained_descriptor(prefix+name)
                        retained[name] = descriptor
                        exported['raw_evidence_sha256'][key] = descriptor['sha256']
                self.save(prefix+'results.json', raw)
                raw_descriptor = self.retained_descriptor(prefix+'results.json')
                retained['results.json'] = raw_descriptor
                result['raw_results_sha256'] = raw_descriptor['sha256']
                row = self.save(php+"-"+laravel+"-"+scope+".json", result) | {"php":php,"laravel":laravel,"scope":scope,"instrumented":instrumented}
                row['retained_evidence'] = retained
                self.pointer["proofs"]["upstream"]["reports"].append(row)
        comparator = Path(current.__file__).parents[1]/'upstream-tests/comparator.py'
        self.write('tools/upstream-tests/comparator.py', comparator.read_text())
        self.bind_pointer()
        self.addCleanup(patch.stopall)
        patch.object(current, 'validate_installed', return_value={}).start()

    def retained_descriptor(self, name):
        data = (self.root/name).read_bytes()
        digest = hashlib.sha256(data).hexdigest()
        return {'evidence':name, 'compression':'none', 'sha256':digest, 'size_bytes':len(data),
                'original_sha256':digest, 'original_size_bytes':len(data)}

    def save(self, name, value):
        self.write(name, json.dumps(value))
        return {"evidence": name, "sha256": current.sha256(self.root/name)}

    def bind_pointer(self):
        self.write('compatibility/current-proof.json', json.dumps(self.pointer))
        self.write('compatibility/map.json', json.dumps({"current_proof": {"status":"current", "matrix":"compatibility/current-proof.json",
            "sha256": current.sha256(self.root/'compatibility/current-proof.json')}}))

    def mutate(self, descriptor, change):
        path = self.root/descriptor['evidence']
        value = json.loads(path.read_text())
        change(value)
        path.write_text(json.dumps(value))
        descriptor['sha256'] = current.sha256(path)
        self.bind_pointer()

    def mutate_upstream_runs(self, row, change):
        raw_descriptor = row['retained_evidence']['results.json']
        raw = json.loads((self.root/raw_descriptor['evidence']).read_text())
        change(raw)
        (self.root/raw_descriptor['evidence']).write_text(json.dumps(raw))
        raw_descriptor.update(self.retained_descriptor(raw_descriptor['evidence']))
        self.mutate(row, lambda summary: (change(summary), summary.update(raw_results_sha256=raw_descriptor['sha256'])))

    def test_complete_policy_bundle_is_accepted(self):
        self.assertTrue(current.validate(self.root, self.pointer)['valid'])

    def test_original_process_bytes_cannot_change_without_digest_failure(self):
        row = self.pointer['proofs']['upstream']['reports'][0]
        descriptor = next(value for key,value in row['retained_evidence'].items() if key.endswith('stdout'))
        (self.root/descriptor['evidence']).write_text('changed process transcript')
        with self.assertRaisesRegex(ValueError, 'digest'): current.validate(self.root, self.pointer)

    def test_recomputed_activation_cannot_be_replaced_by_passed_summary_flags(self):
        row = self.pointer['proofs']['upstream']['reports'][0]
        summary_path = self.root/row['evidence']
        summary = json.loads(summary_path.read_text())
        overlay = next(run for run in summary['runs'] if run['mode'] == 'elide')
        raw = json.loads((self.root/row['retained_evidence']['results.json']['evidence']).read_text())
        original = next(run for run in raw['runs'] if run['mode'] == 'elide')
        descriptor = row['retained_evidence'][original['activation_path']]
        activation_path = self.root/descriptor['evidence']
        activation = json.loads(activation_path.read_text())
        activation['artifact_activated'] = False
        activation_path.write_text(json.dumps(activation))
        descriptor.update(self.retained_descriptor(descriptor['evidence']))
        overlay['raw_evidence_sha256']['activation_path'] = descriptor['sha256']
        summary_path.write_text(json.dumps(summary))
        row['sha256'] = current.sha256(summary_path)
        self.bind_pointer()
        with self.assertRaisesRegex(ValueError, 'Recomputed upstream'): current.validate(self.root, self.pointer)

    def test_missing_retained_artifacts_cannot_use_summary_flags(self):
        row = self.pointer['proofs']['upstream']['reports'][0]
        row['retained_evidence'] = {}
        self.bind_pointer()
        with self.assertRaisesRegex(ValueError, 'retained original'): current.validate(self.root, self.pointer)

    def compress_retained(self, row):
        for descriptor in row['retained_evidence'].values():
            original = (self.root/descriptor['evidence']).read_bytes()
            encoded = gzip.compress(original, mtime=0)
            self.assertEqual(encoded, gzip.compress(original, mtime=0))
            name = descriptor['evidence']+'.gz'
            (self.root/name).write_bytes(encoded)
            descriptor.update(evidence=name, compression='gzip', sha256=hashlib.sha256(encoded).hexdigest(), size_bytes=len(encoded))
        self.bind_pointer()

    def test_deterministic_gzip_retains_exact_raw_upstream_evidence(self):
        for row in self.pointer['proofs']['upstream']['reports']: self.compress_retained(row)
        self.assertTrue(current.validate(self.root, self.pointer)['valid'])

    def test_gzip_corruption_and_truncation_are_rejected_even_when_storage_hash_updated(self):
        row = self.pointer['proofs']['upstream']['reports'][0]
        self.compress_retained(row)
        descriptor = row['retained_evidence']['results.json']
        path = self.root/descriptor['evidence']
        original = path.read_bytes()
        for encoded in (original[:-4], original[:10]+b'corrupt'+original[17:], original+gzip.compress(b'extra',mtime=0), original+b'trailing-bytes'):
            with self.subTest(truncated=len(encoded)<len(original)):
                path.write_bytes(encoded)
                descriptor.update(sha256=hashlib.sha256(encoded).hexdigest(), size_bytes=len(encoded))
                self.bind_pointer()
                with self.assertRaises((ValueError, OSError, EOFError)):
                    current.validate(self.root, self.pointer)

    def test_gzip_original_digest_and_declared_sizes_are_enforced(self):
        row = self.pointer['proofs']['upstream']['reports'][0]
        self.compress_retained(row)
        descriptor = row['retained_evidence']['results.json']
        pristine = copy.deepcopy(descriptor)
        for change in ({'original_sha256':'0'*64}, {'size_bytes':pristine['size_bytes']+1},
                       {'original_size_bytes':pristine['original_size_bytes']+1}, {'compression':'zip'},
                       {'original_size_bytes':64*1024*1024+1}, {'size_bytes':True}, {'original_size_bytes':True}):
            with self.subTest(change=change):
                descriptor.clear(); descriptor.update(pristine | change)
                self.bind_pointer()
                with self.assertRaises(ValueError): current.validate(self.root, self.pointer)

    def test_missing_runtime_pair_is_rejected(self):
        self.mutate(self.pointer['proofs']['repository_ci'], lambda ci: ci['jobs'].pop())
        with self.assertRaises(ValueError): current.validate(self.root, self.pointer)

    def test_narrowed_upstream_suite_coverage_is_rejected(self):
        for row in self.pointer['proofs']['upstream']['reports']:
            if row['scope'] == 'selected':
                self.mutate_upstream_runs(row, lambda report: report.update(runs=report['runs'][:2]))
                break
        with self.assertRaises(ValueError): current.validate(self.root, self.pointer)

    def test_full_scope_cannot_relabel_a_selected_suite(self):
        row = next(row for row in self.pointer['proofs']['upstream']['reports'] if row['scope'] == 'full')
        self.mutate_upstream_runs(row, lambda report: [run.update(suite='container') for run in report['runs']])
        with self.assertRaises(ValueError): current.validate(self.root, self.pointer)

    def test_repository_provenance_mutations_are_rejected(self):
        descriptor = self.pointer['proofs']['repository_ci']
        pristine = json.loads((self.root/descriptor['evidence']).read_text())
        for change in ({'repository':{'full_name':'other/repo'}}, {'head_repository':{'full_name':'fork/repo'}},
                       {'path':'.github/workflows/docs.yml'}, {'event':'pull_request'}, {'head_sha':'0'*40}):
            with self.subTest(change=change):
                self.mutate(descriptor, lambda ci: (ci.clear(), ci.update(copy.deepcopy(pristine) | change)))
                with self.assertRaises(ValueError): current.validate(self.root, self.pointer)

    def test_unbound_pointer_argument_is_rejected(self):
        altered = copy.deepcopy(self.pointer)
        altered['unbound_annotation'] = 'not the pointer saved on disk'
        with self.assertRaises(ValueError): current.validate(self.root, altered)

    def test_map_link_cannot_substitute_a_different_pointer_file(self):
        self.write('compatibility/other.json', json.dumps(self.pointer))
        mapping = json.loads((self.root/'compatibility/map.json').read_text())
        mapping['current_proof']['matrix'] = 'compatibility/other.json'
        mapping['current_proof']['sha256'] = current.sha256(self.root/'compatibility/other.json')
        self.write('compatibility/map.json', json.dumps(mapping))
        with self.assertRaises(ValueError): current.validate(self.root, self.pointer)

    def test_current_production_symlink_is_rejected(self):
        original = self.root/'src/Compiler/Compiler.php'
        content = original.read_bytes()
        original.unlink()
        (self.root/'outside.php').write_bytes(content)
        original.symlink_to(self.root/'outside.php')
        with self.assertRaises(ValueError): current.validate(self.root, self.pointer)

    def test_stale_source_is_rejected_even_with_successful_proofs(self):
        self.write('src/New.php', '<?php // not covered')
        with self.assertRaisesRegex(ValueError, 'stale'): current.validate(self.root, self.pointer)


if __name__ == '__main__':
    unittest.main()
