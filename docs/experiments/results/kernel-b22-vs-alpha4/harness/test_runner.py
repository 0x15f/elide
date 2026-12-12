"""SIMULATED runner protocol tests: never execute PHP, compilers or timed workloads."""
import contextlib, hashlib, importlib.util, io, json, shutil, subprocess, tempfile, types, unittest
from pathlib import Path
from unittest.mock import patch
HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('private_runner',HERE/'run.py'); runner=importlib.util.module_from_spec(spec);spec.loader.exec_module(runner)
EVIDENCE=Path(tempfile.mkdtemp(prefix='simulated-tests-',dir=HERE))

class ProtocolTests(unittest.TestCase):
    def setUp(self):
        self.case=EVIDENCE/self._testMethodName;self.case.mkdir()
        self.base=self.case/'scripts';self.base.mkdir()
        for n in ('plan.json','run.py','worker.php','prepare.php','harness-adaptation.json','readiness-no-clock.php','no-clock-adaptation.json'):shutil.copy2(HERE/n,self.base/n)
        self.base_patch=patch.object(runner,'BASE',self.base);self.base_patch.start();self.addCleanup(self.base_patch.stop)
        self.out=self.case/'attempt';self.out.mkdir()
        self.binary=self.case/'FAKE-PHP-NEVER-EXECUTED';self.binary.write_text('FAKE SCRIPT INPUT ONLY\n')
        self.sdk={}
        for arm in 'AB':
            root=self.case/('sdk-'+arm);(root/'src').mkdir(parents=True);(root/'bin').mkdir();(root/'vendor').mkdir()
            (root/'src/Example.php').write_text('SIMULATED '+arm);(root/'bin/tool').write_text('SIMULATED');(root/'vendor/autoload.php').write_text('SIMULATED SAME DEPENDENCIES');(root/'composer.json').write_text('{}');(root/'composer.lock').write_text('{}')
            self.sdk[arm]={'root':str(root),'production':runner.production(root),'vendor':runner.snapshot(root/'vendor'),'composer_lock_sha256':runner.sha(root/'composer.lock')}
        self.plan=json.loads((self.base/'plan.json').read_text());self.plan.update(status='FROZEN-FOR-PREPARATION',php=str(self.binary),candidate='SIMULATED TEST CANDIDATE ONLY',candidate_production_manifest_sha256=hashlib.sha256(json.dumps(self.sdk['B']['production'],sort_keys=True,separators=(',',':')).encode()).hexdigest())
        runner.write(self.base/'plan.json',self.plan)
        self.workers=[]
        for pair in range(8):
            for arm in 'AB':
                root=self.out/f'pair{pair:02}-{arm}';(root/'.elide-stock').mkdir(parents=True);(root/'bootstrap').mkdir();(root/'app').mkdir();(root/'vendor').mkdir()
                for n in ('app/Workload.php','composer.json','vendor/autoload.php','worker.php'):(root/n).write_text('SIMULATED FIXTURE '+n)
                (root/'.elide-stock/autoload.php').write_text('SIMULATED ARTIFACT');(root/'bootstrap/app.php').write_text('SIMULATED BOOTSTRAP')
                self.workers.append({'pair':pair,'arm':arm,'root':str(root),'artifact':runner.snapshot(root/'.elide-stock'),'inputs':{n:runner.sha(root/n) for n in ('app/Workload.php','composer.json','vendor/autoload.php','worker.php')},'bootstrap':runner.snapshot(root/'bootstrap')})
        self.freeze()
        self.calls=[]
    def freeze(self):
        self.frozen={'schema':1,'phase':'SIMULATED-PREPARED-NOT-MEASURED','plan':self.plan,'script_pins':runner.pins(),'php_binary_sha256':runner.sha(self.binary),'sdk':self.sdk,'workers':self.workers}
        runner.write(self.out/'prepared.json',self.frozen)
        self.approval=self.case/'SIMULATED-APPROVAL.json'
        runner.write(self.approval,{'status':'ROOT-APPROVED','prepared_sha256':runner.sha(self.out/'prepared.json'),'script_pins':runner.pins(),'quiet_slot_audit_sha256':'a'*64,'candidate_review_sha256':'b'*64,'SIMULATED_NOT_REAL_APPROVAL':True})
        self.args=types.SimpleNamespace(output=str(self.out),approval=str(self.approval))
    def result(self,command):
        name=Path(command[9]).parent.name if len(command)>9 else ''
        # Locate worker without assuming exact interpreter option positions.
        worker=next(Path(x) for x in command if str(x).endswith('/worker.php'));self.calls.append(worker.parent.name)
        result={'requests':5000,'warmup_cycles':1024,'correctness':True,'readiness':{key:True for key in ('constructors','methods','graphs','callback','validation_paths5','eight_method_cases')},'php':'8.5.13','laravel':'v13.46.0','samples_ns':[100 if worker.parent.name.endswith('-A') else 80]*5000,'response_hash':'SIMULATED-VERIFIED-CONTENT'}
        result['total_ns']=sum(result['samples_ns'])
        return result
    def run_measure(self,fake):
        with patch.object(runner.subprocess,'run',side_effect=fake),contextlib.redirect_stdout(io.StringIO()):runner.measure(self.args)
    def failed_no_retry(self,fake,expected_calls=None):
        with self.assertRaises((RuntimeError,ValueError,KeyError)):self.run_measure(fake)
        count=len(self.calls)
        if expected_calls is not None:self.assertEqual(count,expected_calls)
        self.assertTrue((self.out/'execution.json').exists());self.assertFalse((self.out/'results.json').exists())
        first=self.out/(self.calls[0]+'.stdout');self.assertTrue(first.exists())
        before=runner.snapshot(self.out)
        with self.assertRaisesRegex(RuntimeError,'One execution only'):self.run_measure(fake)
        self.assertEqual(len(self.calls),count);self.assertEqual(runner.snapshot(self.out),before)
    def test_success_16_balanced_fake_workers(self):
        def fake(command,**kwargs):return subprocess.CompletedProcess(command,0,json.dumps(self.result(command)).encode(),b'')
        self.run_measure(fake)
        expected=[f'pair{i:02}-{a}' for i,order in enumerate(['AB','BA']*4) for a in order]
        self.assertEqual(self.calls,expected);report=runner.read(self.out/'results.json');self.assertEqual(report['geometric_mean_ratio'],1.25);self.assertFalse(report['formal_acceptance_claim']);self.assertFalse(report['http_throughput_claim'])
    def test_wrong_response_retained_no_retry(self):
        def fake(command,**kwargs):
            result=self.result(command)
            if len(self.calls)==2:result['response_hash']='SIMULATED-WRONG-CONTENT'
            return subprocess.CompletedProcess(command,0,json.dumps(result).encode(),b'')
        self.failed_no_retry(fake,2)
    def test_missing_result_retained_no_retry(self):
        def fake(command,**kwargs):self.result(command);return subprocess.CompletedProcess(command,0,b'',b'')
        self.failed_no_retry(fake,1);self.assertEqual((self.out/'pair00-A.stdout').read_bytes(),b'')
    def test_nonzero_retained_no_retry(self):
        def fake(command,**kwargs):self.result(command);return subprocess.CompletedProcess(command,17,b'SIMULATED PARTIAL',b'SIMULATED ERROR')
        self.failed_no_retry(fake,1);self.assertEqual((self.out/'pair00-A.stderr').read_bytes(),b'SIMULATED ERROR')
    def test_changed_source_rejected_before_worker(self):
        (Path(self.sdk['B']['root'])/'src/Example.php').write_text('SIMULATED MUTATION')
        def fake(*args,**kwargs):self.fail('Worker must not start')
        with self.assertRaisesRegex(RuntimeError,'Frozen SDK'):self.run_measure(fake)
        self.assertFalse((self.out/'execution.json').exists())
    def test_candidate_unset_rejected_before_worker(self):
        self.plan.update(status='DRAFT-NOT-AUTHORIZED',candidate_production_manifest_sha256=None);runner.write(self.base/'plan.json',self.plan);self.freeze()
        def fake(*args,**kwargs):self.fail('Worker must not start')
        with self.assertRaisesRegex(RuntimeError,'Draft or unpinned'):self.run_measure(fake)
        self.assertFalse((self.out/'execution.json').exists())
    def test_approval_digest_mismatch_rejected_before_worker(self):
        approval=runner.read(self.approval);approval['prepared_sha256']='0'*64;runner.write(self.approval,approval)
        def fake(*args,**kwargs):self.fail('Worker must not start')
        with self.assertRaisesRegex(RuntimeError,'Missing exact'):self.run_measure(fake)
        self.assertFalse((self.out/'execution.json').exists())
    def test_timeout_retained_no_retry(self):
        def fake(command,**kwargs):self.result(command);raise subprocess.TimeoutExpired(command,300,output=b'SIMULATED BEFORE TIMEOUT',stderr=b'')
        self.failed_no_retry(fake,1);self.assertEqual(runner.read(self.out/'execution.json')[0]['status'],'TIMEOUT')
    def test_false_correctness_retained_no_retry(self):
        def fake(command,**kwargs):
            result=self.result(command);result['correctness']=False
            return subprocess.CompletedProcess(command,0,json.dumps(result).encode(),b'')
        self.failed_no_retry(fake,1)

if __name__=='__main__':
    suite=unittest.defaultTestLoader.loadTestsFromTestCase(ProtocolTests)
    with (EVIDENCE/'test.log').open('w') as stream:result=unittest.TextTestRunner(stream=stream,verbosity=2).run(suite)
    runner.write(EVIDENCE/'SIMULATED-SUMMARY.json',{'simulated':True,'not_performance_evidence':True,'real_workers_or_compilers_launched':False,'tests':result.testsRun,'failures':len(result.failures),'errors':len(result.errors),'success':result.wasSuccessful()})
    print(EVIDENCE)
    print((EVIDENCE/'test.log').read_text())
    raise SystemExit(not result.wasSuccessful())
