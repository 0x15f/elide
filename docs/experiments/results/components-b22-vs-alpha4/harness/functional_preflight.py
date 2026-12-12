"""Private 32-worker clockless canonical correctness/activation preflight, no measurement."""
from pathlib import Path
import importlib.util,json,subprocess
BASE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('runner',BASE/'run.py');runner=importlib.util.module_from_spec(spec);spec.loader.exec_module(runner)
out=BASE/'artifacts-attempt1';frozen=runner.read(out/'prepared.json')
runner.require(not (out/'functional-preflight.json').exists(),'Preserve previous functional attempt; no retry.')
runner.verify(out,frozen);rows=[];runner.write(out/'functional-preflight.json',{'status':'STARTED','timing_executed':False,'workers':rows})
for row in frozen['workers']:
    root=Path(row['root']);name=f"block{row['block']:02}-{row['arm']}";command=[frozen['plan']['php'],*runner.FLAGS,str(root/'readiness-wrapper.php'),'stock','full','native','graphs','transient','0',frozen['sdk'][row['arm']]['root'],row['arm']]
    proc=subprocess.run(command,capture_output=True,timeout=300);(out/(name+'-readiness.stdout')).write_bytes(proc.stdout);(out/(name+'-readiness.stderr')).write_bytes(proc.stderr)
    entry={'block':row['block'],'arm':row['arm'],'position':row['position'],'exit':proc.returncode,'command':command,'stdout_sha256':runner.sha(out/(name+'-readiness.stdout')),'stderr_sha256':runner.sha(out/(name+'-readiness.stderr'))};rows.append(entry);runner.write(out/'functional-preflight.json',{'status':'RUNNING','timing_executed':False,'workers':rows})
    runner.require(proc.returncode==0 and proc.stderr==b'',name+' failed; retain and stop.')
    data=json.loads(proc.stdout);runner.require(data['functional_preflight'] is True and data['elapsed_ns'] is None and data['timing_executed'] is False and data['measured_cycles']==0,'Unexpected timing result.')
    runner.require(data['constructor_ready'] and data['method_ready'] and data['graph_ready'] and data['php']=='8.5.13' and data['laravel']=='v13.46.0' and data['opcache'] is True and data['jit'] is True and data['architecture']=='arm64','Canonical readiness/runtime mismatch.')
    runner.require(data['clockless_cycles_verified']==1025 and data['component_arm']==row['arm'],'Functional count/arm mismatch.')
    print(name+' clockless functional PASS',flush=True)
runner.verify(out,frozen);runner.write(out/'functional-preflight.json',{'status':'PASS','timing_executed':False,'measured_cycles':0,'clockless_correctness_cycles':32*1025,'workers':rows,'prepared_sha256':runner.sha(out/'prepared.json')})
print('All32 clockless workers passed; no timing.',flush=True)
