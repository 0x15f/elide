"""SIMULATED protocol tests only: no API, PHP workload, Docker or workflow execution."""
import copy,datetime,hashlib,json,pathlib,tempfile,unittest,subprocess,sys,shutil
from unittest.mock import patch
import approval_gate as gate
import audit,run,canonical_regions,patch_harness
NOW=datetime.datetime.now(datetime.timezone.utc)
ENV={'GITHUB_ACTIONS':'true','GITHUB_REPOSITORY':'0x15f/elide','GITHUB_RUN_ID':'12345','GITHUB_RUN_ATTEMPT':'1','GITHUB_WORKFLOW_SHA':'d'*40,'GITHUB_WORKFLOW_REF':'0x15f/elide/'+gate.WORKFLOW_PATH+'@refs/heads/main'}
H='a'*64
DUMMY_BYTES=b'<?php // SIMULATED GENERATED ARTIFACT ONLY\n'
DUMMY_HASH=hashlib.sha256(DUMMY_BYTES).hexdigest()

def row(mode,index,stage,ratio=1.0):
    start=NOW+datetime.timedelta(seconds=index*2);end=start+datetime.timedelta(seconds=1)
    q={'mode':mode,'requests':18000 if stage=='kernel' else 20000,'php':'8.5.13','laravel':'v13.46.0',
       'runtime_flags':audit.FLAGS,'opcache':True,'jit':True,'response_hash':H,'throughput':1000*(ratio if mode=='stock' else 1),
       'p50_us':1,'p95_us':2,'p99_us':3,'constructor_ready':True,'method_ready':True,'graph_ready':True,'validation_success_ready':True,'validation_results_ready':True,
       'formal_startup':{'worker_pid':(1 if stage=='kernel' else 101)+index,'os_family':'Linux','architecture':'x86_64','callback_ready':True,'validation_paths5_ready':True,'method_case_count':8,'frozen_elide_owners':{'Elide\\Dummy':H},'fixture_root':'/SIMULATED-FIXTURE','timed_artifacts_before':{'D.php':DUMMY_HASH} if mode=='stock' else [],'timed_artifacts_after':{'D.php':DUMMY_HASH} if mode=='stock' else []}}
    if stage=='kernel':q['trial']=index//2+1
    else:q.update(pair=index//2,order=index%2,started_at_utc=start.isoformat(),ended_at_utc=end.isoformat(),internal_warmup_requests=1024,elapsed_ms=20000*1000/q['throughput'])
    return q

def payload(stage,ratio=1.0):
    rows=[]
    for pair in range(20):
        for mode in (['native','stock'] if pair%2==0 else ['stock','native']):rows.append(row(mode,len(rows),stage,ratio))
    if stage=='kernel':return {'smoke':False,'trials':20,'requests_per_process':18000,'samples':rows}
    return {'smoke':False,'diagnostics':False,'options':{'mode':'stock','pairs':20,'requests':20000,'concurrency':8,'warmup':256},'raw':{m:[x for x in rows if x['mode']==m] for m in ['native','stock']},'execution_order':[{k:x[k] for k in ['pair','mode','order','started_at_utc','ended_at_utc']} for x in rows]}

class Client:
    def __init__(self,fetch):self.fn=fetch;self.calls=0;self.closed=False
    def fetch(self,path):self.calls+=1;return self.fn(path)
    def close(self):self.closed=True

class ProtocolTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory(prefix='elide-linux-SIMULATED-');self.b=pathlib.Path(self.temp.name)
        self.ready={'schema':1,'phase':'PREPARED-NOT-MEASURED','github':gate.context(ENV),'experiment_id':'new-candidate-linux-001','candidate_commit':'c'*40,'preregistration_commit':'d'*40,'plan_sha256':H,'runner_sha256':H,'workflow_sha256':H,'runtime':{'path':'SIMULATED-PHP-NOT-EXECUTABLE'},'frozen_root':str(self.b),'elide_source_owners':{'Elide\\Dummy':H},'expected_stock_owners':['Elide\\Dummy']}
        self.path=self.b/'ready.json';self.path.write_text(json.dumps(self.ready));self.digest=gate.sha(self.path);self.upload={'artifact_id':9,'artifact_digest':H};self.up=self.b/'upload.json';self.up.write_text(json.dumps(self.upload));self.out=self.b/'result'
        self.ctx=gate.context(ENV)
        self.approval={'schema':1,'decision':'approve-one-execution','approval_version':1,'repository':'0x15f/elide','workflow_run_id':'12345','workflow_run_attempt':1,'experiment_id':self.ready['experiment_id'],'candidate_commit':'c'*40,'preregistration_commit':'d'*40,'plan_sha256':H,'ready_sha256':self.digest,'runner_sha256':H,'workflow_sha256':H,'prepared_artifact_id':9,'prepared_artifact_digest':H,'executed_workflow_commit':self.ctx['workflow_sha'],'executed_workflow_ref':self.ctx['workflow_ref'],'genuine_executed_change_reviewed':True,'approved_at_utc':(NOW-datetime.timedelta(seconds=10)).isoformat(),'expires_at_utc':(NOW+datetime.timedelta(seconds=600)).isoformat()}
        self.ctx=gate.context(ENV)
    def tearDown(self):self.temp.cleanup()
    def found(self,data=None):return {'raw':json.dumps(data or self.approval).encode(),'main_commit':'e'*40,'blob_sha':'f'*40}
    def gate_wait(self,client,**kw):return gate.wait(self.path,self.ready,self.digest,self.upload,self.ctx,client,self.b/'approval.json',utcnow=lambda:NOW,**kw)
    def test_valid_approval_bound_to_immutable_commit(self):
        c=Client(lambda p:self.found());r=self.gate_wait(c);self.assertEqual(r['public_main_commit'],'e'*40);self.assertTrue(c.closed);self.assertEqual(c.calls,1)
    def test_every_binding_mutation_fails_without_polling_replacement(self):
        for key in ['workflow_run_id','workflow_run_attempt','ready_sha256','plan_sha256','candidate_commit','runner_sha256','workflow_sha256','prepared_artifact_id','prepared_artifact_digest','approval_version','executed_workflow_commit','executed_workflow_ref','genuine_executed_change_reviewed']:
            with self.subTest(key=key):
                p=self.b/'approval.json'
                if p.exists():p.unlink()
                bad=copy.deepcopy(self.approval);bad[key]='WRONG';c=Client(lambda path:self.found(bad))
                with self.assertRaises(gate.GateError):self.gate_wait(c)
                self.assertEqual(c.calls,1)
    def test_ready_TOCTOU_rejected(self):
        def swap(path):
            changed=copy.deepcopy(self.ready);changed['frozen_root']='ALTERED';self.path.write_text(json.dumps(changed));a=copy.deepcopy(self.approval);a['ready_sha256']=gate.sha(self.path);return self.found(a)
        with self.assertRaisesRegex(gate.GateError,'Ready bytes changed'):self.gate_wait(Client(swap))
    def test_bounded_wait_missing_approval(self):
        clock=[0];c=Client(lambda p:None)
        with self.assertRaisesRegex(gate.GateError,'expired'):self.gate_wait(c,monotonic=lambda:clock[0],sleep=lambda n:clock.__setitem__(0,clock[0]+n))
        self.assertEqual(clock[0],1800);self.assertTrue(c.closed)
    def test_wrong_attempt_or_repo_rejected(self):
        for k,v in [('GITHUB_RUN_ATTEMPT','2'),('GITHUB_REPOSITORY','someone/else'),('GITHUB_RUN_ID','../x')]:
            with self.assertRaises(gate.GateError):gate.context(dict(ENV,**{k:v}))
    def test_expired_or_future_approval_rejected(self):
        for key,v in [('expires_at_utc',NOW.isoformat()),('approved_at_utc',(NOW+datetime.timedelta(seconds=1)).isoformat())]:
            bad=copy.deepcopy(self.approval);bad[key]=v
            with self.assertRaises(gate.GateError):gate.validate(json.dumps(bad).encode(),self.ready,self.digest,self.upload,self.ctx,NOW)
    def execute(self,launch,before_timing=None,wait_transform=None):
        record={'approval':copy.deepcopy(self.approval)}
        def fake_wait(*args):
            if wait_transform:wait_transform(record)
            args[6].write_text(json.dumps(record));return record
        def fake_network(*args,**kw):return type('P',(),{'returncode':0,'stdout':b'LOOPBACK_BIND_AND_CLOSE_PASS\n','stderr':b''})()
        with patch.object(run.subprocess,'run',fake_network),patch.object(run.os,'killpg',lambda *args:None):
            return run.execute(self.path,self.up,self.out,environ=ENV,client=Client(lambda p:None),wait_fn=fake_wait,verify_fn=lambda r,c:None,runtime_fn=lambda r,e:{'SIMULATED':True},quiet_fn=lambda r:before_timing() if before_timing else {'pass':True},launch=launch)
    def launch(self,stage_data=None,code=0):
        calls=[]
        def launch(command,**kw):
            stage='kernel' if any(x.endswith('/application.php') for x in command) else 'socket';calls.append(stage)
            data=(stage_data or {}).get(stage,payload(stage,1.0));root=self.out/'execution-fixtures'/('elide-application-benchmark-'+('1' if stage=='kernel' else '2')*12);(root/'app').mkdir(parents=True);(root/'.elide-stock').mkdir();shutil.copy2(pathlib.Path(__file__).parent/'originals/Workload.php',root/'app/Workload.php');(root/'.elide-stock/D.php').write_bytes(DUMMY_BYTES)
            rows=data['samples'] if stage=='kernel' else [x for values in data['raw'].values() for x in values]
            for q in rows:q['formal_startup']['fixture_root']=str(root)
            kw['stdout'].write(json.dumps(data).encode());kw['stdout'].flush()
            return type('Process',(),{'pid':99999999,'wait':lambda self,timeout:code})()
        return launch,calls
    def test_statistically_failed_kernel_still_runs_socket_and_retains_target_fail(self):
        launch,calls=self.launch();terminal=self.execute(launch);self.assertEqual(calls,['kernel','socket']);self.assertFalse(terminal['target_met']);self.assertEqual(terminal['status'],'COMPLETE')
        self.assertEqual(json.loads((self.out/'audit.json').read_text())['socket']['one_sided_95_critical'],1.96)
        with self.assertRaises(FileExistsError):self.execute(launch)
        self.assertEqual(calls,['kernel','socket'])
    def test_correctness_failure_stops_socket_and_preserves_outputs(self):
        k=payload('kernel');k['samples'][0]['response_hash']='b'*64;launch,calls=self.launch({'kernel':k})
        with self.assertRaises(gate.GateError):self.execute(launch)
        self.assertEqual(calls,['kernel']);self.assertTrue((self.out/'kernel.json').exists());self.assertEqual(json.loads((self.out/'terminal.json').read_text())['status'],'FAILED_NO_ACCEPTANCE')
    def test_final_expiry_and_ready_mutation_prevent_any_worker(self):
        def expire(record):record['approval']['expires_at_utc']=(NOW-datetime.timedelta(seconds=1)).isoformat()
        launch,calls=self.launch()
        with self.assertRaises(gate.GateError):self.execute(launch,wait_transform=expire)
        self.assertEqual(calls,[])
    def test_invalid_digest_prevents_wait_or_worker(self):
        self.up.write_text(json.dumps(dict(self.upload,artifact_digest='z'*64)));launch,calls=self.launch()
        with self.assertRaisesRegex(gate.GateError,'digest'):self.execute(launch)
        self.assertEqual(calls,[])
    def test_rows_missing_duplicate_pid_order_runtime_or_chronology_reject(self):
        for kind in ['pid','order','runtime','clock','count']:
            data=payload('socket')
            if kind=='pid':data['raw']['stock'][0]['formal_startup']['worker_pid']=data['raw']['native'][0]['formal_startup']['worker_pid']
            if kind=='order':data['raw']['native'][0]['pair']=19
            if kind=='runtime':data['raw']['stock'][0]['jit']=False
            if kind=='clock':data['raw']['native'][0]['ended_at_utc']=NOW.isoformat()
            if kind=='count':data['options']['requests']=1
            with self.subTest(kind=kind),self.assertRaises(gate.GateError):audit.stage_correctness('socket',data,self.ready)
    def test_original_statistics_use_all20_and_conservative_socket_bound(self):
        result=audit.audit(payload('kernel',1.7),payload('socket',1.7),self.ready);self.assertTrue(result['target_met']);self.assertAlmostEqual(result['socket']['one_sided_95_lower'],1.7)
        self.assertEqual(result['socket']['sample_variance_denominator'],19);self.assertEqual(len(result['socket']['paired_ratios']),20)

    def test_ready_changed_during_preflights_prevents_workers(self):
        def change():
            altered=copy.deepcopy(self.ready);altered['frozen_root']='ALTERED';self.path.write_text(json.dumps(altered));return {'pass':True}
        launch,calls=self.launch()
        with self.assertRaisesRegex(gate.GateError,'Ready changed before timing'):self.execute(launch,before_timing=change)
        self.assertEqual(calls,[])
    def test_nonzero_stage_retains_stderr_and_no_socket(self):
        launch,calls=self.launch(code=2)
        with self.assertRaises(gate.GateError):self.execute(launch)
        self.assertEqual(calls,['kernel']);self.assertTrue((self.out/'kernel.stderr').exists());self.assertEqual(json.loads((self.out/'execution.json').read_text())[0]['exit_code'],2)

    def test_actual_artifact_mismatch_stops_before_socket(self):
        k=payload('kernel');k['samples'][1]['formal_startup']['timed_artifacts_before']={'D.php':H};k['samples'][1]['formal_startup']['timed_artifacts_after']={'D.php':H};launch,calls=self.launch({'kernel':k})
        with self.assertRaisesRegex(gate.GateError,'Actual retained timed artifact differs'):self.execute(launch)
        self.assertEqual(calls,['kernel']);self.assertTrue((self.out/'execution-fixtures/elide-application-benchmark-111111111111/.elide-stock/D.php').exists())
    def test_wrong_workflow_ref_or_sha_rejects(self):
        for key,value in [('GITHUB_WORKFLOW_REF','0x15f/elide/'+gate.WORKFLOW_PATH+'@refs/heads/other'),('GITHUB_WORKFLOW_SHA','not-a-commit')]:
            with self.assertRaises(gate.GateError):gate.context(dict(ENV,**{key:value}))

class CanonicalTests(unittest.TestCase):
    def setUp(self):
        self.t=tempfile.TemporaryDirectory(prefix='elide-linux-CANONICAL-');self.b=pathlib.Path(self.t.name);self.dest=self.b/'benchmarks';patch_harness.apply(pathlib.Path(__file__).parent/'originals',self.dest,'/opt/elide/sdk')
    def tearDown(self):self.t.cleanup()
    def test_full_reconstruction_rejects_untimed_native_or_stock_or_workload_changes(self):
        for name,needle in [('application.php',"'framework.stock-helpers'"),('application.php',"' Example '"),('http.php',"'concurrency' => $smoke ? 2 : 8")]:
            original=(pathlib.Path(__file__).parent/'originals'/name).read_text();expected=patch_harness.expected(original,name,'/opt/elide/sdk');self.assertIn(needle,expected);mutated=expected.replace(needle,needle+' /*changed*/',1);self.assertNotEqual(mutated,patch_harness.expected(original,name,'/opt/elide/sdk'))
    def test_timed_cycle_exact_original_sha(self):
        data=(self.dest/'application.php').read_bytes();tail=canonical_regions.region(data,b'$cycle = static function ()');cycle=tail[:tail.index(b'\n};')+3];self.assertEqual(hashlib.sha256(cycle).hexdigest(),canonical_regions.CYCLE_SHA)

class VerifyTests(unittest.TestCase):
    """Real temporary Git/source mutations, still no PHP workload or external API."""
    def setUp(self):
        self.t=tempfile.TemporaryDirectory(prefix='elide-linux-VERIFY-SIMULATED-');self.b=pathlib.Path(self.t.name);self.repo=self.b/'git';self.repo.mkdir();self.sdk=self.b/'frozen';self.sdk.mkdir()
        self.workflow=self.repo/gate.WORKFLOW_PATH;self.workflow.parent.mkdir(parents=True);self.workflow.write_text('# SIMULATED WORKFLOW ONLY\n')
        (self.repo/'src').mkdir();(self.repo/'src/Dummy.php').write_text('<?php // SIMULATED SOURCE ONLY\n');(self.repo/'composer.json').write_text('{"name":"0x15f/elide"}\n');self.git('init','-q');self.git('add','.');self.git('-c','user.name=ElideProtocolTest','-c','user.email=protocol@example.invalid','commit','-qm','SIMULATED candidate');candidate=self.git('rev-parse','HEAD').strip()
        (self.repo/'docs').mkdir();(self.repo/'docs/plan.md').write_text('SIMULATED plan only\n');self.git('add','.');self.git('-c','user.name=ElideProtocolTest','-c','user.email=protocol@example.invalid','commit','-qm','SIMULATED preregistration');prereg=self.git('rev-parse','HEAD').strip()
        shutil.copytree(self.repo/'src',self.sdk/'src');shutil.copy2(self.repo/'composer.json',self.sdk/'composer.json');patch_harness.apply(pathlib.Path(__file__).parent/'originals',self.sdk/'benchmarks',str(self.sdk));(self.sdk/'app').mkdir()
        canonical=pathlib.Path(__file__).parent/'originals/Workload.php';shutil.copy2(canonical,self.sdk/'app/Workload.php')
        self.ctx=dict(gate.context(ENV),workflow_sha=prereg);base=pathlib.Path(__file__).parent
        self.ready={'schema':1,'phase':'PREPARED-NOT-MEASURED','github':self.ctx,'candidate_commit':candidate,'preregistration_commit':prereg,'runner_sha256':gate.sha(base/'run.py'),'plan_path':str(self.repo/'docs/plan.md'),'plan_sha256':gate.sha(self.repo/'docs/plan.md'),'committed_plan_path':'docs/plan.md','workflow_path':str(self.workflow),'workflow_sha256':gate.sha(self.workflow),'runtime':{'path':sys.executable,'sha256':gate.sha(pathlib.Path(sys.executable).resolve())},'pinned_files':{n:{'path':str(base/n),'sha256':gate.sha(base/n)} for n in run.PINNED_MODULES},'inventory_roots':{'sdk':{'path':str(self.sdk),'files':run.snapshot(self.sdk)}},'production_identity':{'git_root':str(self.repo),'files':{n:str(self.sdk/n) for n in ['src/Dummy.php','composer.json']}},'preparation_review':{'canonical_regions_verified':True,'native_and_stock_clockless_pass':True,'helper37_pass':True},'frozen_root':str(self.sdk),'source_sdk_root':str(self.sdk),'canonical_originals_root':str(base/'originals'),'canonical_fixture_workload_path':str(self.sdk/'app/Workload.php')}
    def git(self,*args):return subprocess.check_output(['git',*args],cwd=self.repo,stderr=subprocess.DEVNULL,text=True)
    def tearDown(self):self.t.cleanup()
    def test_complete_fixture_verifies_then_production_change_rejects(self):
        run.verify(self.ready,self.ctx);(self.sdk/'src/Dummy.php').write_text('CHANGED')
        with self.assertRaisesRegex(gate.GateError,'inventory changed'):run.verify(self.ready,self.ctx)
    def test_added_untracked_source_rejects(self):
        (self.sdk/'src/Injected.php').write_text('ADDED')
        with self.assertRaisesRegex(gate.GateError,'inventory changed'):run.verify(self.ready,self.ctx)
    def test_missing_production_identity_or_helper_path_rejects(self):
        bad=copy.deepcopy(self.ready);bad['production_identity']['files'].pop('src/Dummy.php')
        with self.assertRaisesRegex(gate.GateError,'Complete installed'):run.verify(bad,self.ctx)
        duplicate=self.b/'audit.py';shutil.copy2(pathlib.Path(__file__).parent/'audit.py',duplicate);bad=copy.deepcopy(self.ready);bad['pinned_files']['audit.py']['path']=str(duplicate)
        with self.assertRaisesRegex(gate.GateError,'helper path'):run.verify(bad,self.ctx)
    def test_changed_bootstrap_rejects_even_if_snapshot_recomputed(self):
        p=self.sdk/'benchmarks/application.php';p.write_text(p.read_text().replace("'framework.stock-helpers'","'graphs.pure'",1));bad=copy.deepcopy(self.ready);bad['inventory_roots']['sdk']['files']=run.snapshot(self.sdk)
        with self.assertRaisesRegex(gate.GateError,'exact startup/report-only'):run.verify(bad,self.ctx)

    def test_actual_workflow_bytes_and_required_module_set_reject(self):
        altered=self.b/'different-workflow.yml';altered.write_text('# OTHER WORKFLOW\n');bad=copy.deepcopy(self.ready);bad['workflow_path']=str(altered);bad['workflow_sha256']=gate.sha(altered)
        with self.assertRaisesRegex(gate.GateError,'Actual executed workflow differs'):run.verify(bad,self.ctx)
        bad=copy.deepcopy(self.ready);bad['pinned_files'].pop('audit.py')
        with self.assertRaisesRegex(gate.GateError,'pin set incomplete'):run.verify(bad,self.ctx)

if __name__=='__main__':unittest.main(verbosity=2)
