"""PRIVATE prototype. No main/service/workflow/benchmark action occurs on import."""
import argparse, datetime, hashlib, json, os, pathlib, signal, subprocess, sys, tempfile, re
from approval_gate import GateError, GitHub, context, require, sha, wait, validate, WORKFLOW_PATH
from audit import audit, stage_correctness
from canonical_regions import verify as verify_regions
BASE=pathlib.Path(__file__).resolve().parent
FLAGS=["-d","opcache.enable_cli=1","-d","opcache.file_update_protection=0","-d","opcache.jit=tracing","-d","opcache.jit_buffer_size=64M"]
STAGE_TIMEOUT=1800
PINNED_MODULES={"approval_gate.py","audit.py","canonical_regions.py","patch_harness.py","startup-template.txt","artifact-template.txt","run.py","freeze.py"}
PHP_PROBE=r'$s=opcache_get_status(false); echo json_encode(["php"=>PHP_VERSION,"os_family"=>PHP_OS_FAMILY,"architecture"=>php_uname("m"),"zts"=>(bool)PHP_ZTS,"flags"=>array_combine(["opcache.enable_cli","opcache.file_update_protection","opcache.jit","opcache.jit_buffer_size"],array_map(ini_get(...),["opcache.enable_cli","opcache.file_update_protection","opcache.jit","opcache.jit_buffer_size"])),"opcache"=>$s["opcache_enabled"]??false,"jit"=>$s["jit"]["on"]??false,"curl"=>extension_loaded("curl")],JSON_THROW_ON_ERROR);'
BIND_PROBE=r'$s=stream_socket_server("tcp://127.0.0.1:0",$n,$e); if($s===false){throw new RuntimeException($e);} fclose($s); echo "LOOPBACK_BIND_AND_CLOSE_PASS\n";'
class Cancelled(GateError): pass

def read(path): return json.loads(path.read_text())
def record(path,data):
    path.parent.mkdir(parents=True,exist_ok=True)
    with tempfile.NamedTemporaryFile(mode="w",dir=path.parent,prefix=".journal-",delete=False) as f:
        json.dump(data,f,indent=2);f.write("\n");f.flush();os.fsync(f.fileno());name=f.name
    os.replace(name,path)
def stamp(): return datetime.datetime.now(datetime.timezone.utc).isoformat()
def snapshot(root):
    require(root.is_dir() and not root.is_symlink(),"Frozen root missing or symlinked")
    files={}
    for p in sorted(root.rglob("*")):
        require(not p.is_symlink(),"Frozen source symlink is not permitted")
        if p.is_file(): files[str(p.relative_to(root))]=sha(p)
    return files

def verify(ready,ctx):
    require(ready.get("schema")==1 and ready.get("phase")=="PREPARED-NOT-MEASURED","Unsupported ready manifest")
    require(ready["github"]==ctx,"Ready workflow identity mismatch")
    require(ready["candidate_commit"] not in ["b22d5a3d059727b68c17a447927f4b8db9cd2a40","77ff46ca68cc47af91559aa1fbcc01bdce8b68a2"],"Old candidate is not a genuinely new confirmation")
    for n in ["candidate_commit","preregistration_commit"]:
        require(len(ready[n])==40 and all(x in "0123456789abcdef" for x in ready[n]),"Commit identity missing")
    require(sha(pathlib.Path(__file__).resolve())==ready["runner_sha256"],"Runner changed")
    require(PINNED_MODULES<=set(ready["pinned_files"]),"Protocol helper pin set incomplete")
    for n in PINNED_MODULES:require(pathlib.Path(ready["pinned_files"][n]["path"]).resolve()==(BASE/n).resolve(),"Protocol helper path mismatch")
    for row in ready["pinned_files"].values():require(sha(pathlib.Path(row["path"]))==row["sha256"],"Pinned protocol/proof file changed")
    require(sha(pathlib.Path(ready["plan_path"]))==ready["plan_sha256"],"Plan changed")
    require(sha(pathlib.Path(ready["workflow_path"]))==ready["workflow_sha256"],"Workflow changed")
    require(sha(pathlib.Path(ready["runtime"]["path"]).resolve())==ready["runtime"]["sha256"],"PHP binary changed")
    for row in ready["inventory_roots"].values():require(snapshot(pathlib.Path(row["path"]))==row["files"],"Frozen source/dependency/artifact inventory changed")
    verify_regions(ready)
    identity=ready["production_identity"]
    actual_workflow=subprocess.check_output(["git","show",ctx["workflow_sha"]+":"+WORKFLOW_PATH],cwd=identity["git_root"])
    require(hashlib.sha256(actual_workflow).hexdigest()==ready["workflow_sha256"],"Actual executed workflow differs from approved workflow bytes")
    git_names=subprocess.check_output(["git","ls-tree","-r","--name-only",ready["candidate_commit"],"--","src","bin","composer.json"],cwd=identity["git_root"]).decode().splitlines()
    require(set(git_names)==set(identity["files"]) and "composer.json" in git_names and any(n.startswith("src/") for n in git_names),"Complete installed production Git identity missing")
    for name,file in identity["files"].items():
        original=subprocess.check_output(["git","show",ready["candidate_commit"]+":"+name],cwd=identity["git_root"])
        require(hashlib.sha256(original).hexdigest()==sha(pathlib.Path(file)),"Installed production differs from candidate Git identity")
    plan=subprocess.check_output(["git","show",ready["preregistration_commit"]+":"+ready["committed_plan_path"]],cwd=identity["git_root"])
    require(hashlib.sha256(plan).hexdigest()==ready["plan_sha256"],"Plan was not committed at preregistration identity")
    changes=subprocess.check_output(["git","diff","--name-only",ready["candidate_commit"],ready["preregistration_commit"],"--","src","bin","benchmarks","composer.json"],cwd=identity["git_root"])
    require(not changes.strip(),"Candidate/preregistration changed measured source")
    require(ready["preparation_review"]["canonical_regions_verified"] is True,"Canonical timed-region proof missing")
    require(ready["preparation_review"]["native_and_stock_clockless_pass"] is True,"Clockless readiness missing")
    require(ready["preparation_review"]["helper37_pass"] is True,"Original helper identity proof missing")

def child_env(output):
    home=output/"home";temporary=output/"execution-fixtures"
    home.mkdir(exist_ok=False);temporary.mkdir(exist_ok=False)
    # Polling/API/Actions tokens, application secrets and arbitrary parent env do not enter PHP children.
    return {"PATH":os.environ.get("PATH","/usr/bin:/bin"),"HOME":str(home),"TMPDIR":str(temporary),"LANG":"C.UTF-8","LC_ALL":"C.UTF-8","TZ":"UTC"}

def runtime_probe(ready,env):
    p=subprocess.run([ready["runtime"]["path"],*FLAGS,"-r",PHP_PROBE],capture_output=True,env=env,timeout=30)
    require(p.returncode==0 and not p.stderr,"Runtime startup probe failed")
    actual=json.loads(p.stdout)
    expected={"php":"8.5.13","os_family":"Linux","architecture":"x86_64","zts":False,
        "flags":{"opcache.enable_cli":"1","opcache.file_update_protection":"0","opcache.jit":"tracing","opcache.jit_buffer_size":"64M"},"opcache":True,"jit":True,"curl":True}
    require(actual==expected,"Actual runtime is not the preregistered Linux runtime")
    return actual

def quiet(ready):
    """Known owned paths only; no unrelated process arguments are retained."""
    allowed={os.getpid()};pid=os.getpid()
    while pid>1:
        try:
            line=pathlib.Path('/proc/'+str(pid)+'/stat').read_text();pid=int(line[line.rfind(')')+2:].split()[1]);allowed.add(pid)
        except (OSError,ValueError,IndexError): break
    roots=[row["path"] for row in ready["inventory_roots"].values()]
    roots.append(str(BASE));matches=[]
    for p in pathlib.Path('/proc').iterdir():
        if not p.name.isdigit() or int(p.name) in allowed:continue
        try:
            cmd=(p/'cmdline').read_bytes().replace(b'\0',b' ').decode('utf-8','replace')
            if any(root in cmd for root in roots):matches.append({"pid":int(p.name),"executable":(p/'comm').read_text().strip()})
        except OSError: continue
    containers=subprocess.run(["docker","ps","-q","--no-trunc"],capture_output=True,text=True,timeout=10)
    require(containers.returncode==0,"Docker quiet-state observation unavailable")
    running=containers.stdout.splitlines()
    require(not matches and not running,"Owned processes or Docker containers are active")
    return {"pass":True,"matching_owned_processes":matches,"running_containers":running,"observed_at_utc":stamp(),
        "scope":"Single fresh Actions VM, known task paths and no running Docker containers; not proof of idle hypervisor"}

def stage_command(stage,ready):
    php=ready["runtime"]["path"];root=pathlib.Path(ready["frozen_root"])
    if stage=="kernel":return [php,*FLAGS,str(root/'benchmarks/application.php'),"--cached-graphs","--requests=18000","--confirm=stock","--json"]
    return [php,*FLAGS,str(root/'benchmarks/http.php'),"--mode=stock","--pairs=20","--requests=20000","--concurrency=8","--warmup=256"]

def actual_artifacts(stage,data,ready,output):
    from canonical_regions import WORKLOAD_SHA
    rows=stage_correctness(stage,data,ready)
    roots={};all_roots=set();expected_parent=(output/'execution-fixtures').resolve()
    for row in rows:
        proof=row['formal_startup'];root=pathlib.Path(proof['fixture_root']).resolve();all_roots.add(str(root))
        require(root.parent==expected_parent and re.fullmatch(r'elide-application-benchmark-[a-f0-9]{12}',root.name) is not None,'Actual fixture escaped owned execution directory')
        require(sha(root/'app/Workload.php')==WORKLOAD_SHA,'Actual exported application workload changed')
        if row['mode']=='stock':
            actual=snapshot(root/'.elide-stock')
            require(actual==proof['timed_artifacts_before']==proof['timed_artifacts_after'],'Actual retained timed artifact differs from before/after worker hashes')
            roots[str(root)]=actual
    require(len(roots)==1 and len(all_roots)==1,'All40 stage workers must use one retained fixture')
    return {'stage':stage,'retained_fixture_roots':roots,'actual_artifacts_before_after_and_retained_bytes_verified':True}

def run_stage(stage,ready,output,env,journal,launch=subprocess.Popen):
    event={"stage":stage,"status":"STARTED","started_at_utc":stamp(),"command":stage_command(stage,ready)}
    journal.append(event);record(output/'execution.json',journal)
    proc=None
    try:
        with (output/(stage+'.json')).open('xb') as stdout,(output/(stage+'.stderr')).open('xb') as stderr:
            proc=launch(event["command"],cwd=ready["frozen_root"],env=env,stdout=stdout,stderr=stderr,start_new_session=True)
            code=proc.wait(timeout=STAGE_TIMEOUT)
        event.update(status="EXITED",exit_code=code,ended_at_utc=stamp());record(output/'execution.json',journal)
        require(code==0,"Stage startup/correctness/runtime/crash failure; no retry")
        require((output/(stage+'.stderr')).stat().st_size==0,"Stage stderr nonempty; retained")
        data=read(output/(stage+'.json'));stage_correctness(stage,data,ready)
        record(output/(stage+'-actual-artifacts.json'),actual_artifacts(stage,data,ready,output))
        event.update(correctness_valid=True,raw_sha256=sha(output/(stage+'.json')));record(output/'execution.json',journal)
        return data
    except BaseException as e:
        event.update(status="FAILED",ended_at_utc=stamp(),failure_type=type(e).__name__);record(output/'execution.json',journal)
        if proc is not None:
            try:os.killpg(proc.pid,signal.SIGTERM)
            except ProcessLookupError:pass
            try:proc.wait(timeout=10)
            except subprocess.TimeoutExpired:
                try:os.killpg(proc.pid,signal.SIGKILL)
                except ProcessLookupError:pass
                proc.wait(timeout=10)
        raise

def execute(ready_path,upload_path,output,environ=None,client=None,wait_fn=wait,verify_fn=verify,
            runtime_fn=runtime_probe,quiet_fn=quiet,launch=subprocess.Popen):
    environ=os.environ if environ is None else environ
    initial_raw=ready_path.read_bytes();initial_ready_sha=hashlib.sha256(initial_raw).hexdigest();ready=json.loads(initial_raw);ctx=context(environ);output.mkdir(parents=True,exist_ok=False)
    # The lock is exclusive even for approval timeout/startup failures: no resume/retry of the same run.
    with (output/'attempt-lock.json').open('x') as lock:json.dump({"created_at_utc":stamp(),"github":ctx,"ready_sha256":sha(ready_path)},lock)
    (output/'ready-copy.json').write_bytes(initial_raw)
    journal=[];record(output/'execution.json',journal)
    terminal={"status":"STARTED","github":ctx,"ready_sha256":sha(ready_path),"timing_started":False,"target_met":None}
    try:
        verify_fn(ready,ctx)
        upload=read(upload_path)
        require(type(upload.get("artifact_id")) is int and upload["artifact_id"]>0,"Prepared upload artifact ID missing")
        require(isinstance(upload.get("artifact_digest"),str) and re.fullmatch(r"[a-f0-9]{64}",upload["artifact_digest"]) is not None,"Prepared artifact digest missing")
        if client is None:
            token=environ.get("GH_TOKEN") or environ.get("GITHUB_TOKEN");require(bool(token),"Read-only approval API token missing");client=GitHub(token)
        require(sha(ready_path)==initial_ready_sha,"Ready changed before approval wait")
        approval=wait_fn(ready_path,ready,initial_ready_sha,upload,ctx,client,output/'approval-record.json')
        require(sha(ready_path)==initial_ready_sha,"Ready changed after approval wait")
        # No network polling/downloads/uploads are performed after wait returns.
        verify_fn(ready,ctx)
        env=child_env(output);record(output/'runtime-preflight.json',runtime_fn(ready,env));record(output/'quiet-pre.json',quiet_fn(ready))
        network=subprocess.run([ready['runtime']['path'],*FLAGS,'-r',BIND_PROBE],capture_output=True,env=env,timeout=30)
        record(output/'network-preflight.json',{"exit":network.returncode,"stdout":network.stdout.decode(),"stderr":network.stderr.decode(),"elapsed_metrics":None})
        require(network.returncode==0 and network.stdout==b'LOOPBACK_BIND_AND_CLOSE_PASS\n' and not network.stderr,"Same-context loopback preflight failed")
        require(sha(ready_path)==initial_ready_sha,"Ready changed before timing")
        validate(json.dumps(approval['approval']).encode(),ready,initial_ready_sha,upload,ctx,datetime.datetime.now(datetime.timezone.utc))
        terminal['timing_started']=True;record(output/'terminal.json',terminal)
        kernel=run_stage('kernel',ready,output,env,journal,launch)
        # A statistical kernel failure does not skip socket. No ratio/bound is read here.
        socket=run_stage('socket',ready,output,env,journal,launch)
        require(sha(ready_path)==initial_ready_sha and sha(output/'ready-copy.json')==initial_ready_sha,"Ready changed during execution")
        verify_fn(ready,ctx);record(output/'quiet-post.json',quiet_fn(ready))
        result=audit(kernel,socket,ready);result['approval_sha256']=sha(output/'approval-record.json');record(output/'audit.json',result)
        terminal.update(status='COMPLETE',target_met=result['target_met'],audit_sha256=sha(output/'audit.json'))
    except BaseException as e:
        terminal.update(status='FAILED_NO_ACCEPTANCE',failure_type=type(e).__name__,reason=str(e),target_met=False)
        raise
    finally:
        if client is not None:client.close()
        terminal['ended_at_utc']=stamp();record(output/'terminal.json',terminal)
    return terminal

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--ready',type=pathlib.Path,required=True);p.add_argument('--upload',type=pathlib.Path,required=True);p.add_argument('--output',type=pathlib.Path,required=True);args=p.parse_args()
    def cancel(signum,frame):raise Cancelled('Runner signal '+str(signum))
    signal.signal(signal.SIGTERM,cancel);signal.signal(signal.SIGINT,cancel)
    execute(args.ready.resolve(),args.upload.resolve(),args.output.resolve())
if __name__=='__main__':main()
