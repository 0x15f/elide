"""Injected protocol tests only: no PHP, Docker, clocks, or real benchmark worker is executed."""
from pathlib import Path
from types import SimpleNamespace
import importlib.util,json,tempfile,unittest
from unittest.mock import patch

BASE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('runner',BASE/'run.py');runner=importlib.util.module_from_spec(spec);spec.loader.exec_module(runner)

class Protocol(unittest.TestCase):
    def setUp(self):
        self.out=Path(tempfile.mkdtemp(prefix='SIMULATED-runner-',dir=BASE));self.calls=[]
        plan=runner.read(BASE/'plan.json');workers=[]
        for block,order in enumerate(plan['order']):
            for position,arm in enumerate(order):workers.append({'block':block,'position':position,'arm':arm,'root':str(self.out/f'block{block:02}-{arm}'),'artifact':{}})
        self.frozen={'plan':plan,'script_pins':runner.pins(),'workers':workers,'sdk':{arm:{'root':'SIMULATED-'+arm} for arm in 'ADVP'}}
        runner.write(self.out/'prepared.json',self.frozen)
        for name in ('functional-preflight.json','component-diagnostics.json'):runner.write(self.out/name,{'status':'PASS'})
        self.approval=self.out/'SIMULATED-APPROVAL.json';runner.write(self.approval,{'status':'ROOT-APPROVED','prepared_sha256':runner.sha(self.out/'prepared.json'),'script_pins':runner.pins(),'quiet_slot_audit_sha256':'SIMULATED','candidate_review_sha256':'SIMULATED'})
        self.args=SimpleNamespace(output=str(self.out),approval=str(self.approval));self.mode='success'

    def fake(self,command,**kwargs):
        self.calls.append(command)
        raw={'requests':5000,'warmup_cycles':1024,'correctness':True,'readiness':{k:True for k in ['constructors','methods','graphs','callback','validation_paths5','eight_method_cases']},'php':'8.5.13','laravel':'v13.46.0','samples_ns':[1]*5000,'total_ns':5000,'response_hash':'SIMULATED-RESPONSE'}
        if self.mode=='mismatch' and len(self.calls)==2:raw['response_hash']='SIMULATED-OTHER'
        if self.mode=='false':raw['correctness']=False
        if self.mode=='missing':raw.pop('requests')
        if self.mode=='timeout':raise runner.subprocess.TimeoutExpired(command,300,output=b'SIMULATED partial',stderr=b'SIMULATED timeout')
        return SimpleNamespace(returncode=9 if self.mode=='nonzero' else 0,stdout=json.dumps(raw).encode(),stderr=b'SIMULATED stderr' if self.mode=='stderr' else b'')

    def execute(self,verify=None):
        with patch.object(runner,'verify',verify or (lambda *_:None)),patch.object(runner,'snapshot',lambda *_:{}),patch.object(runner.subprocess,'run',self.fake):runner.measure(self.args)

    def test_balanced_32_success(self):
        self.execute();self.assertEqual(len(self.calls),32)
        observed=[Path(c[-7]).name for c in self.calls]
        # The selected worker path itself is independent from raw output naming.
        self.assertEqual([Path(c[9]).parent.name for c in self.calls],[f"block{r['block']:02}-{r['arm']}" for r in self.frozen['workers']])
        result=runner.read(self.out/'results.json');self.assertFalse(result['http_throughput_claim']);self.assertFalse(result['formal_acceptance_claim'])
        self.assertEqual(set(result['comparisons']),set('DVP'));self.assertTrue(result['shared_baseline_comparisons_correlated'])
        for comparison in result['comparisons'].values():self.assertEqual(comparison['geometric_mean_ratio'],1)

    def test_mismatch_failfast_retained_no_retry(self):
        self.mode='mismatch'
        with self.assertRaisesRegex(RuntimeError,'Response hash'):self.execute()
        self.assertEqual(len(self.calls),2);self.assertEqual(len(runner.read(self.out/'execution.json')),2)
        self.assertTrue((self.out/'block00-D.stdout').exists())
        with self.assertRaisesRegex(RuntimeError,'Execution already attempted'):self.execute()
        self.assertEqual(len(self.calls),2)

    def test_failure_variants(self):
        for mode in ('false','missing','timeout','nonzero','stderr'):
            with self.subTest(mode=mode):
                self.setUp();self.mode=mode
                with self.assertRaises((RuntimeError,KeyError)):self.execute()
                self.assertEqual(len(self.calls),1);self.assertEqual(len(runner.read(self.out/'execution.json')),1)
                self.assertTrue((self.out/'block00-A.stdout').exists());self.assertTrue((self.out/'block00-A.stderr').exists())

    def test_source_verification_before_worker(self):
        def fail(*_):raise RuntimeError('SIMULATED source mismatch')
        with self.assertRaisesRegex(RuntimeError,'source mismatch'):self.execute(verify=fail)
        self.assertEqual(self.calls,[]);self.assertFalse((self.out/'execution.json').exists())

    def test_approval_digest_before_worker(self):
        approval=runner.read(self.approval);approval['prepared_sha256']='WRONG';runner.write(self.approval,approval)
        with self.assertRaisesRegex(RuntimeError,'root approval'):self.execute()
        self.assertEqual(self.calls,[])

    def test_functional_proof_required(self):
        runner.write(self.out/'component-diagnostics.json',{'status':'FAILED'})
        with self.assertRaisesRegex(RuntimeError,'proof missing'):self.execute()
        self.assertEqual(self.calls,[])

    def test_t7_math_and_plan_balance(self):
        self.assertAlmostEqual(runner.t7quantile(.95),1.894578605,places=8)
        self.assertAlmostEqual(runner.t7quantile(.975),2.364624252,places=8)
        self.assertAlmostEqual(runner.t7cdf(runner.t7quantile(1-.05/3)),1-.05/3,places=14)
        import collections
        order=self.frozen['plan']['order'];self.assertTrue(all(collections.Counter(row)==collections.Counter('ADVP') for row in order))
        self.assertTrue(all(collections.Counter(row[position] for row in order)==collections.Counter({k:2 for k in 'ADVP'}) for position in range(4)))
        self.assertEqual(set(collections.Counter((r[i],r[i+1]) for r in order for i in range(3)).values()),{2})

if __name__=='__main__':unittest.main()
