"""PRIVATE functional preparation only; invokes clockless canonical readiness, not measure."""
from pathlib import Path
import importlib.util,json,subprocess,shutil
BASE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('runner',BASE/'run.py');runner=importlib.util.module_from_spec(spec);spec.loader.exec_module(runner)
out=BASE/'artifacts-b22d5a3-attempt1'; frozen=runner.read(out/'prepared.json')
runner.require(not (out/'functional-preflight.json').exists(),'Retain existing functional attempt.')
runner.verify(out,frozen)
rows=[];runner.write(out/'functional-preflight.json',{'status':'STARTED','timing_executed':False,'workers':rows})
for row in frozen['workers']:
 root=Path(row['root']);name=f"pair{row['pair']:02}-{row['arm']}"
 for source in ('readiness-no-clock.php','readiness-wrapper.php'):shutil.copy2(BASE/source,root/source)
 command=[frozen['plan']['php'],*runner.FLAGS,str(root/'readiness-wrapper.php'),'stock','full','native','graphs','transient','0',frozen['sdk'][row['arm']]['root'],row['arm']]
 proc=subprocess.run(command,capture_output=True,timeout=300)
 (out/(name+'-readiness.stdout')).write_bytes(proc.stdout);(out/(name+'-readiness.stderr')).write_bytes(proc.stderr)
 result={'pair':row['pair'],'arm':row['arm'],'exit':proc.returncode,'stdout_sha256':runner.sha(out/(name+'-readiness.stdout')),'stderr_sha256':runner.sha(out/(name+'-readiness.stderr')),'command':command}
 rows.append(result);runner.write(out/'functional-preflight.json',{'status':'RUNNING','timing_executed':False,'workers':rows})
 runner.require(proc.returncode==0 and proc.stderr==b'',name+' functional failure; preserved, no retry')
 data=json.loads(proc.stdout)
 runner.require(data['functional_preflight'] is True and data['elapsed_ns'] is None and data['timing_executed'] is False and data['measured_cycles']==0,'Unexpected measured result')
 runner.require(data['constructor_ready'] and data['method_ready'] and data['graph_ready'] and data['php']=='8.5.13' and data['laravel']=='v13.46.0','Canonical readiness/runtime mismatch')
 if row['arm']=='B':runner.require(data['new_di_policy_accepted'] is True and data['validation_helper_guards_removed'] is True and data['direct_pipeline_branch_emitted'] is True,'Candidate branch/policy inactive')
 print(name+' clockless functional PASS',flush=True)
runner.verify(out,frozen)
runner.write(out/'functional-preflight.json',{'status':'PASS','timing_executed':False,'measured_cycles':0,'clockless_correctness_cycles':16*1025,'workers':rows,'prepared_sha256':runner.sha(out/'prepared.json'),'wrapper_sha256':runner.sha(BASE/'readiness-wrapper.php'),'preflight_runner_sha256':runner.sha(BASE/'functional_preflight.py'),'no_clock_adaptation_sha256':runner.sha(BASE/'no-clock-adaptation.json')})
print('All16 clockless correctness/readiness workers PASS; no measurement authorization or timing execution.',flush=True)
