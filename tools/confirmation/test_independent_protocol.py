"""SIMULATED ONLY: no API, PHP, services, workflow or benchmark execution."""
import copy,datetime,hashlib,json,pathlib,signal,subprocess,tempfile,unittest
from unittest.mock import patch
import approval_gate as gate
import audit
import run

NOW=datetime.datetime.now(datetime.timezone.utc)
CTX={"repository":"0x15f/elide","run_id":"123456","run_attempt":1,"workflow_sha":"d"*40,"workflow_ref":"0x15f/elide/"+gate.WORKFLOW_PATH+"@refs/heads/main"}
ENV={"GITHUB_ACTIONS":"true","GITHUB_REPOSITORY":"0x15f/elide","GITHUB_RUN_ID":"123456","GITHUB_RUN_ATTEMPT":"1","GH_TOKEN":"SIMULATED_NOT_A_TOKEN","GITHUB_WORKFLOW_SHA":CTX["workflow_sha"],"GITHUB_WORKFLOW_REF":CTX["workflow_ref"]}
READY={"schema":1,"phase":"PREPARED-NOT-MEASURED","github":CTX,"experiment_id":"future-linux-one","candidate_commit":"a"*40,"preregistration_commit":"b"*40,"plan_sha256":"c"*64,"runner_sha256":"d"*64,"workflow_sha256":"e"*64,"inventory_roots":{"old":{"path":"/SIMULATED_SOURCE_A","files":{}}},"elide_source_owners":{"Elide\\Dummy":"a"*64},"expected_stock_owners":["Elide\\Dummy"],"runtime":{"path":"/SIMULATED_NO_PHP_EXECUTION"},"frozen_root":"/SIMULATED_NO_EXECUTION"}
UPLOAD={"artifact_id":123,"artifact_digest":"f"*64}
def approval(ready_sha):
 return {"schema":1,"decision":"approve-one-execution","approval_version":1,"repository":CTX["repository"],"workflow_run_id":CTX["run_id"],"workflow_run_attempt":1,"experiment_id":READY["experiment_id"],"candidate_commit":READY["candidate_commit"],"preregistration_commit":READY["preregistration_commit"],"plan_sha256":READY["plan_sha256"],"ready_sha256":ready_sha,"runner_sha256":READY["runner_sha256"],"workflow_sha256":READY["workflow_sha256"],"prepared_artifact_id":UPLOAD["artifact_id"],"prepared_artifact_digest":UPLOAD["artifact_digest"],"genuine_executed_change_reviewed":True,"executed_workflow_commit":CTX["workflow_sha"],"executed_workflow_ref":CTX["workflow_ref"],"approved_at_utc":NOW.isoformat(),"expires_at_utc":(NOW+datetime.timedelta(minutes=10)).isoformat()}
def common(mode,pid,requests,throughput):
 return {"mode":mode,"requests":requests,"php":"8.5.13","laravel":"v13.46.0","runtime_flags":dict(audit.FLAGS),"opcache":True,"jit":True,"formal_startup":{"worker_pid":pid,"os_family":"Linux","architecture":"x86_64","frozen_elide_owners":{"Elide\\Dummy":"a"*64},"callback_ready":True,"validation_paths5_ready":True,"method_case_count":8,"fixture_root":"/SIMULATED-FIXTURE","timed_artifacts_before":{"D.php":"a"*64} if mode=="stock" else [],"timed_artifacts_after":{"D.php":"a"*64} if mode=="stock" else []},"constructor_ready":True,"method_ready":True,"graph_ready":True,"validation_success_ready":True,"validation_results_ready":True,"response_hash":"0"*64,"throughput":throughput,"p50_us":1,"p95_us":2,"p99_us":3}
def data(kernel_ratio=2,socket_ratio=2):
 kernel={"smoke":False,"trials":20,"requests_per_process":18000,"samples":[]};socket={"smoke":False,"diagnostics":False,"options":{"mode":"stock","pairs":20,"requests":20000,"concurrency":8,"warmup":256},"raw":{"native":[],"stock":[]},"execution_order":[]}
 for i in range(20):
  for pos,mode in enumerate(["native","stock"] if i%2==0 else ["stock","native"]):
   k=common(mode,100+2*i+pos,18000,100*(kernel_ratio if mode=="stock" else 1));k['trial']=i+1;kernel['samples'].append(k)
   s=common(mode,200+2*i+pos,20000,100*(socket_ratio if mode=="stock" else 1));s.update(pair=i,order=pos,internal_warmup_requests=1024,elapsed_ms=20000*1000/s['throughput'])
   start=NOW+datetime.timedelta(seconds=(2*i+pos)*2);end=start+datetime.timedelta(seconds=1);event={"pair":i,"mode":mode,"order":pos,"started_at_utc":start.isoformat(),"ended_at_utc":end.isoformat()};s.update(started_at_utc=event['started_at_utc'],ended_at_utc=event['ended_at_utc']);socket['raw'][mode].append(s);socket['execution_order'].append(event)
 return kernel,socket

class Tests(unittest.TestCase):
 def test_every_approval_binding_rejects_change(self):
  valid=approval('0'*64)
  gate.validate(json.dumps(valid).encode(),READY,'0'*64,UPLOAD,CTX,NOW)
  for field in ['decision','approval_version','repository','workflow_run_id','workflow_run_attempt','experiment_id','candidate_commit','preregistration_commit','plan_sha256','ready_sha256','runner_sha256','workflow_sha256','prepared_artifact_id','prepared_artifact_digest','genuine_executed_change_reviewed','executed_workflow_commit','executed_workflow_ref']:
   changed=dict(valid);changed[field]=False if type(changed[field]) is bool else (999 if type(changed[field]) is int else 'WRONG')
   with self.subTest(field=field),self.assertRaises(gate.GateError):gate.validate(json.dumps(changed).encode(),READY,'0'*64,UPLOAD,CTX,NOW)
 def test_expired_future_and_unbounded_approval_rejected(self):
  for approved,expires in [(NOW-datetime.timedelta(minutes=2),NOW-datetime.timedelta(minutes=1)),(NOW+datetime.timedelta(seconds=1),NOW+datetime.timedelta(minutes=2)),(NOW,NOW+datetime.timedelta(minutes=31))]:
   obj=approval('0'*64);obj.update(approved_at_utc=approved.isoformat(),expires_at_utc=expires.isoformat())
   with self.assertRaises(gate.GateError):gate.validate(json.dumps(obj).encode(),READY,'0'*64,UPLOAD,CTX,NOW)
 def test_wrong_attempt_rejected(self):
  env=dict(ENV,GITHUB_RUN_ATTEMPT='2')
  with self.assertRaises(gate.GateError):gate.context(env)
 def test_kernel_statistical_failure_does_not_invalidate_socket_data(self):
  k,s=data(.5,2);audit.stage_correctness('kernel',k,READY);result=audit.audit(k,s,READY)
  self.assertFalse(result['kernel']['criterion_met']);self.assertTrue(result['target_met']);self.assertEqual(1.96,result['socket']['one_sided_95_critical']);self.assertEqual(19,result['socket']['sample_variance_denominator'])
 def test_bad_order_wrong_counts_or_reused_processes_rejected(self):
  k,s=data();bad=copy.deepcopy(k);bad['samples'][1]['mode']='native'
  with self.assertRaises(gate.GateError):audit.stage_correctness('kernel',bad,READY)
  bad=copy.deepcopy(s);bad['raw']['stock'][0]['requests']=19999
  with self.assertRaises(gate.GateError):audit.stage_correctness('socket',bad,READY)
  bad=copy.deepcopy(k);bad['samples'][1]['formal_startup']['worker_pid']=bad['samples'][0]['formal_startup']['worker_pid']
  with self.assertRaises(gate.GateError):audit.stage_correctness('kernel',bad,READY)
 def test_socket_uses_complete_elapsed_wall_time(self):
  k,s=data();s['raw']['stock'][0]['elapsed_ms']*=2
  with self.assertRaises(gate.GateError):audit.audit(k,s,READY)
 def test_actual_workflow_identity_required(self):
  for key,value in [('GITHUB_WORKFLOW_SHA','wrong'),('GITHUB_WORKFLOW_REF','0x15f/elide/'+gate.WORKFLOW_PATH+'@refs/heads/not-main')]:
   with self.assertRaises(gate.GateError):gate.context(dict(ENV,**{key:value}))
 def test_retained_actual_artifact_must_match_witnesses(self):
  import shutil
  out=pathlib.Path(tempfile.mkdtemp(prefix='elide-linux-review-retained-'));root=out/'execution-fixtures/elide-application-benchmark-123456abcdef';(root/'app').mkdir(parents=True);(root/'.elide-stock').mkdir();shutil.copy2(pathlib.Path(__file__).parent/'originals/Workload.php',root/'app/Workload.php')
  artifact=root/'.elide-stock/D.php';artifact.write_bytes(b'SIMULATED_ARTIFACT_NOT_EXECUTABLE');digest=hashlib.sha256(artifact.read_bytes()).hexdigest();k,_=data()
  for row in k['samples']:
   proof=row['formal_startup'];proof['fixture_root']=str(root)
   if row['mode']=='stock':proof['timed_artifacts_before']=proof['timed_artifacts_after']={'D.php':digest}
  self.assertTrue(run.actual_artifacts('kernel',k,READY,out)['actual_artifacts_before_after_and_retained_bytes_verified'])
  artifact.write_bytes(b'ALTERED_SIMULATED_ARTIFACT')
  with self.assertRaises(gate.GateError):run.actual_artifacts('kernel',k,READY,out)
  artifact.write_bytes(b'SIMULATED_ARTIFACT_NOT_EXECUTABLE')
  run.actual_artifacts('kernel',k,READY,out)
  other=out/'execution-fixtures/elide-application-benchmark-abcdef123456';(other/'app').mkdir(parents=True);shutil.copy2(root/'app/Workload.php',other/'app/Workload.php');k['samples'][0]['formal_startup']['fixture_root']=str(other)
  with self.assertRaisesRegex(gate.GateError,'one retained fixture'):run.actual_artifacts('kernel',k,READY,out)
 def test_nonzero_child_partial_outputs_and_no_retry(self):
  out=pathlib.Path(tempfile.mkdtemp(prefix='elide-linux-review-partial-'));calls=[];kills=[]
  class Fake:
   pid=999999999
   def wait(self,timeout):return 7
  def launch(command,**kw):calls.append(command);kw['stdout'].write(b'SIMULATED_PARTIAL');kw['stderr'].write(b'SIMULATED_ERROR');return Fake()
  with patch.object(run.os,'killpg',side_effect=lambda pid,sig:kills.append((pid,sig))),self.assertRaises(gate.GateError):run.run_stage('kernel',READY,out,{},[],launch)
  self.assertEqual(1,len(calls));self.assertEqual(b'SIMULATED_PARTIAL',(out/'kernel.json').read_bytes());self.assertEqual('FAILED',json.loads((out/'execution.json').read_text())[0]['status']);self.assertEqual([(999999999,signal.SIGTERM)],kills)

if __name__=='__main__':unittest.main(verbosity=2)
