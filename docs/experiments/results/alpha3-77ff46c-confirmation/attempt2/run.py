import pathlib,json,subprocess,hashlib,sys,datetime,os
base=pathlib.Path(__file__).resolve().parent
ready=json.loads((base/'ready.json').read_text())
approval=json.loads((base/'START-APPROVAL.json').read_text())
assert approval['allow_timing'] is True and approval['candidate_commit']==ready['commit']
assert hashlib.sha256((base/'ready.json').read_bytes()).hexdigest()==approval['ready_sha256']
assert hashlib.sha256((base/'plan.md').read_bytes()).hexdigest()==approval['plan_sha256']
assert hashlib.sha256(pathlib.Path(__file__).read_bytes()).hexdigest()==ready['runner']['sha256']
committed_plan=subprocess.check_output(['git','show',approval['preregistration_commit']+':docs/experiments/elide-60-confirmation-77ff46c-alpha3-attempt2-plan.md'])
assert hashlib.sha256(committed_plan).hexdigest()==approval['plan_sha256']
assert subprocess.check_output(['git','diff','--name-only',ready['commit'],approval['preregistration_commit'],'--','src','bin','benchmarks','composer.json']).strip()==b''
assert hashlib.sha256(pathlib.Path(ready['runtime']['path']).read_bytes()).hexdigest()==ready['runtime']['sha256']
for name,h in ready['preparation_proofs'].items():
    assert hashlib.sha256((base/name).read_bytes()).hexdigest()==h,name
for stage in ['kernel','socket']:
    for suffix in ['json','err']:
        if pathlib.Path(ready['outputs'][stage][suffix]).exists(): raise RuntimeError('Attempt output already exists')
for name,digest in ready['files'].items():
    if hashlib.sha256((pathlib.Path(ready['frozen'])/name).read_bytes()).hexdigest()!=digest: raise RuntimeError('Frozen input changed: '+name)
assert not (base/'network-preflight.json').exists(),'Network preflight output already exists'
(base/'execution-fixtures').mkdir(exist_ok=False)
os.environ['TMPDIR']=str(base/'execution-fixtures')
assert approval['launch_context']=='require_escalated-local-loopback'
network_code='$probe = stream_socket_server("tcp://127.0.0.1:0", $errorNumber, $errorText); if ($probe === false) { throw new RuntimeException($errorText); } fclose($probe); echo "LOOPBACK_BIND_AND_CLOSE_PASS\\n";'
network=subprocess.run([ready['runtime']['path'],'-r',network_code],capture_output=True,text=True)
network_record={'purpose':'untimed bind-and-close before any measurement under same runner launch context','exit':network.returncode,'stdout':network.stdout,'stderr':network.stderr,'launch_context':approval['launch_context'],'elapsed_metrics':None}
(base/'network-preflight.json').write_text(json.dumps(network_record,indent=2)+'\n')
assert network.returncode==0 and network.stdout=='LOOPBACK_BIND_AND_CLOSE_PASS\n' and network.stderr=='','Local TCP preflight failed; no measurement started'
log=[]
for stage in ['kernel','socket']:
    started=datetime.datetime.now(datetime.timezone.utc).isoformat()
    print(stage.upper()+' START '+started,flush=True)
    with open(ready['outputs'][stage]['json'],'x') as out,open(ready['outputs'][stage]['err'],'x') as err:
        result=subprocess.run(ready['commands'][stage],stdout=out,stderr=err)
    item={'stage':stage,'started':started,'ended':datetime.datetime.now(datetime.timezone.utc).isoformat(),'exit':result.returncode}
    log.append(item);(base/'execution.json').write_text(json.dumps(log,indent=2))
    if pathlib.Path(ready['outputs'][stage]['err']).read_text(): raise RuntimeError(stage+' stderr nonempty; retained')
    if result.returncode: raise RuntimeError(stage+' correctness/crash stop; raw outputs retained')
    data=json.load(open(ready['outputs'][stage]['json']))
    rows=data['samples'] if stage=='kernel' else [r for rr in data['raw'].values() for r in rr]
    assert len(rows)==40
    flags={'opcache.enable_cli':'1','opcache.file_update_protection':'0','opcache.jit':'tracing','opcache.jit_buffer_size':'64M'}
    for row in rows:
        assert row['runtime_flags']==flags and row['opcache'] and row['jit']
        assert row['php']=='8.5.13' and row['laravel']=='v13.46.0'
        if row['mode']=='stock':
            proof=row['formal_startup']
            assert row['constructor_ready'] and row['method_ready'] and row['graph_ready']
            assert proof['callback_ready'] and proof['validation_paths5_ready'] and proof['method_case_count']==8
            assert proof['frozen_elide_owners']
    assert len({row['response_hash'] for row in rows})==1
    if stage=='kernel': assert data['trials']==20 and data['requests_per_process']==18000
    else: assert data['options']=={'mode':'stock','pairs':20,'requests':20000,'concurrency':8,'warmup':256}
    item['correctness_valid']=True;item['raw_sha256']=hashlib.sha256(pathlib.Path(ready['outputs'][stage]['json']).read_bytes()).hexdigest()
    (base/'execution.json').write_text(json.dumps(log,indent=2))
    print(stage.upper()+' TERMINAL 0; correctness validated',flush=True)
print('BOTH STAGES COMPLETE; results retained',flush=True)
