#!/usr/bin/env python3
"""PRIVATE four-arm preparation/runner. No action occurs on import; measurement requires root approval."""
from pathlib import Path
import argparse, datetime, hashlib, json, math, os, shutil, statistics, subprocess

BASE = Path(__file__).resolve().parent
REPO = Path('{{REPO}}')
FIXTURE = Path('{{CANONICAL_PREPARATION}}/fixtures/elide-application-benchmark-b2be7e389084')
BASELINE_SDK = Path('{{EARLIER_PREPARATION}}/sdk-frozen-88dda7d/A')
FLAGS = ['-d','opcache.enable_cli=1','-d','opcache.file_update_protection=0','-d','opcache.jit=tracing','-d','opcache.jit_buffer_size=64M']

def sha(path): return hashlib.sha256(Path(path).read_bytes()).hexdigest()
def read(path): return json.loads(Path(path).read_text())
def write(path, value): Path(path).write_text(json.dumps(value, indent=2)+'\n')
def now(): return datetime.datetime.now(datetime.timezone.utc).isoformat()
def require(condition, message):
    if not condition: raise RuntimeError(message)
def snapshot(root): return {str(p.relative_to(root)):sha(p) for p in sorted(Path(root).rglob('*')) if p.is_file()}
def production(root):
    root=Path(root)
    return {**{'src/'+p:h for p,h in snapshot(root/'src').items()},**{'bin/'+p:h for p,h in snapshot(root/'bin').items()},'composer.json':sha(root/'composer.json')}
def git_production(commit):
    names=subprocess.check_output(['git','ls-tree','-r','--name-only',commit,'--','src','bin','composer.json'],cwd=REPO).decode().splitlines()
    return {n:hashlib.sha256(subprocess.check_output(['git','show',commit+':'+n],cwd=REPO)).hexdigest() for n in names}
def pins(): return {n:sha(BASE/n) for n in ('plan.json','component-source-manifest.json','run.py','worker.php','prepare.php','readiness-no-clock.php','readiness-wrapper.php','harness-adaptation.json','no-clock-adaptation.json','functional_preflight.py','diagnostics.py')}

def create_fixture(root, sdk):
    shutil.copytree(FIXTURE,root,ignore=shutil.ignore_patterns('.elide*','run.php','readiness-no-clock.php','vendor'))
    (root/'vendor').mkdir()
    loader='<?php require_once '+json.dumps(str(sdk/'vendor/autoload.php'))+"; spl_autoload_register(static function ($class) { if (str_starts_with($class, 'ApplicationBenchmark\\\\')) { require_once __DIR__.'/../app/Workload.php'; } });"
    (root/'vendor/autoload.php').write_text(loader)
    for name in ('worker.php','readiness-no-clock.php','readiness-wrapper.php'): shutil.copy2(BASE/name,root/name)

def prepare(args):
    out=Path(args.output).resolve();require(not out.exists(),'Output must be absent; preserve every preparation attempt.');out.mkdir(parents=True)
    plan=read(BASE/'plan.json');components=read(BASE/'component-source-manifest.json')
    require(plan['status']=='FROZEN-FOR-PREPARATION-NOT-TIMING','Draft plan; stop.')
    require(plan['component_source_manifest_sha256']==sha(BASE/'component-source-manifest.json'),'Component manifest changed.')
    expected=git_production(plan['baseline_commit']);require(production(BASELINE_SDK)==expected,'Baseline SDK differs from exact Git production.')
    require(not any(p.is_symlink() for p in (BASELINE_SDK/'vendor').rglob('*')),'Dependency tree contains symlinks.')
    vendor=snapshot(BASELINE_SDK/'vendor');lock=sha(BASELINE_SDK/'composer.lock');sdks={}
    for arm, component in components['arms'].items():
        root=out/('sdk-'+arm);root.mkdir()
        for directory in ('src','bin'): shutil.copytree(BASELINE_SDK/directory,root/directory)
        for name in ('composer.json','composer.lock'): shutil.copy2(BASELINE_SDK/name,root/name)
        # Immutable hardlinks share dependency storage, not source or generated files.
        # Every byte is verified before and after preparation/execution; no dependency mutation is authorized.
        shutil.copytree(BASELINE_SDK/'vendor',root/'vendor',copy_function=os.link)
        arm_expected=dict(expected)
        for name,digest in component['overrides'].items():
            data=subprocess.check_output(['git','show',plan['component_source_commit']+':'+name],cwd=REPO)
            require(hashlib.sha256(data).hexdigest()==digest,'Component Git source hash mismatch.')
            (root/name).parent.mkdir(parents=True,exist_ok=True);(root/name).write_bytes(data);arm_expected[name]=digest
        require(production(root)==arm_expected,'Component altered unrelated production bytes.')
        require(snapshot(root/'vendor')==vendor and sha(root/'composer.lock')==lock,'Dependencies changed.')
        sdks[arm]={'root':str(root),'production':arm_expected,'vendor':vendor,'composer_lock_sha256':lock,'component_override_files':list(component['overrides'])}
    workers=[];write(out/'preparation-journal.json',{'status':'STARTED','workers':workers,'timing_executed':False})
    for block,order in enumerate(plan['order']):
        for position,arm in enumerate(order):
            name=f'block{block:02}-{arm}';root=out/name;create_fixture(root,Path(sdks[arm]['root']))
            command=[plan['php'],str(BASE/'prepare.php'),str(root)];proc=subprocess.run(command,capture_output=True,timeout=300)
            (out/(name+'-prepare.stdout')).write_bytes(proc.stdout);(out/(name+'-prepare.stderr')).write_bytes(proc.stderr)
            event={'block':block,'position':position,'arm':arm,'exit':proc.returncode,'command':command};workers.append(event);write(out/'preparation-journal.json',{'status':'RUNNING','workers':workers,'timing_executed':False})
            require(proc.returncode==0 and proc.stderr==b'',name+' compilation failed; preserve attempt and stop.')
            event.update(root=str(root),artifact=snapshot(root/'.elide-stock'),inputs={n:sha(root/n) for n in ('app/Workload.php','composer.json','vendor/autoload.php','worker.php','readiness-no-clock.php','readiness-wrapper.php')},bootstrap=snapshot(root/'bootstrap'))
            print(name+' prepared',flush=True)
    require(len(workers)==32 and len({w['inputs']['app/Workload.php'] for w in workers})==1,'Wrong worker count or workload drift.')
    frozen={'schema':1,'phase':'PREPARED-NOT-MEASURED','prepared_at':now(),'plan':plan,'script_pins':pins(),'php_binary_sha256':sha(Path(plan['php']).resolve()),'sdk':sdks,'workers':workers,'fixture_workload_sha256':sha(FIXTURE/'app/Workload.php'),'dependency_storage':'hardlinks to immutable identical baseline vendor; no symlinks; dependencies not mutated'}
    write(out/'prepared.json',frozen);verify(out,frozen);write(out/'preparation-journal.json',{'status':'PASS','workers':workers,'timing_executed':False,'prepared_sha256':sha(out/'prepared.json')})
    print('Prepared only; no measurement approval exists.',flush=True)

def verify(out,frozen):
    require(pins()==frozen['script_pins'] and read(BASE/'plan.json')==frozen['plan'],'Plan or scripts changed.')
    require(sha(Path(frozen['plan']['php']).resolve())==frozen['php_binary_sha256'],'PHP binary changed.')
    for entry in frozen['sdk'].values():
        root=Path(entry['root']);require(production(root)==entry['production'],'SDK production changed.')
        require(snapshot(root/'vendor')==entry['vendor'] and sha(root/'composer.lock')==entry['composer_lock_sha256'],'Dependencies changed.')
    for row in frozen['workers']:
        root=Path(row['root']);require(snapshot(root/'.elide-stock')==row['artifact'],'Artifact changed.')
        require(all(sha(root/n)==h for n,h in row['inputs'].items()) and snapshot(root/'bootstrap')==row['bootstrap'],'Fixture inputs changed.')

def t7cdf(value):
    theta=math.atan(value/math.sqrt(7))
    return .5+(10*theta+7.5*math.sin(2*theta)+1.5*math.sin(4*theta)+math.sin(6*theta)/6)/(10*math.pi)
def t7quantile(probability):
    lo,hi=0.,100.
    for _ in range(100):
        mid=(lo+hi)/2
        if t7cdf(mid)<probability:lo=mid
        else:hi=mid
    return (lo+hi)/2

def measure(args):
    out=Path(args.output).resolve();frozen=read(out/'prepared.json');approval=read(args.approval)
    require(not (out/'execution.json').exists(),'Execution already attempted; no retry/exclusion.')
    require(approval.get('status')=='ROOT-APPROVED' and approval.get('prepared_sha256')==sha(out/'prepared.json') and approval.get('script_pins')==pins(),'Missing exact post-freeze root approval.')
    require(approval.get('quiet_slot_audit_sha256') and approval.get('candidate_review_sha256'),'Missing root-attested isolation/review digests.')
    require(read(out/'functional-preflight.json')['status']=='PASS' and read(out/'component-diagnostics.json')['status']=='PASS','Functional/actual invocation proof missing.')
    verify(out,frozen);journal=[];write(out/'execution.json',journal);response_hash=None
    for row in frozen['workers']:
        name=f"block{row['block']:02}-{row['arm']}";command=[frozen['plan']['php'],*FLAGS,str(Path(row['root'])/'worker.php'),'stock','full','native','graphs','transient','5000',frozen['sdk'][row['arm']]['root']]
        event={'block':row['block'],'arm':row['arm'],'position':row['position'],'started_at':now(),'command':command,'status':'STARTED'};journal.append(event);write(out/'execution.json',journal)
        try:
            proc=subprocess.run(command,capture_output=True,timeout=300);stdout,stderr,code=proc.stdout,proc.stderr,proc.returncode
        except subprocess.TimeoutExpired as error:stdout,stderr,code=error.stdout or b'',error.stderr or b'',None
        (out/(name+'.stdout')).write_bytes(stdout);(out/(name+'.stderr')).write_bytes(stderr)
        event.update(ended_at=now(),exit_code=code,stdout_sha256=sha(out/(name+'.stdout')),stderr_sha256=sha(out/(name+'.stderr')),status='EXITED' if code is not None else 'TIMEOUT');write(out/'execution.json',journal)
        require(code==0 and stderr==b'',name+' failed; retain all outputs and stop without retry.')
        result=json.loads(stdout);keys={'constructors','methods','graphs','callback','validation_paths5','eight_method_cases'}
        require(result['requests']==5000 and result['warmup_cycles']==1024 and result['correctness'] is True and set(result['readiness'])==keys and all(v is True for v in result['readiness'].values()),'Correctness/readiness failed.')
        require(result['php']=='8.5.13' and result['laravel']=='v13.46.0' and len(result['samples_ns'])==5000,'Runtime/sample count differs.')
        require(all(type(t) is int and t>0 for t in result['samples_ns']) and sum(result['samples_ns'])==result['total_ns'],'Invalid elapsed samples.')
        require(response_hash is None or result['response_hash']==response_hash,'Response hash differs.');response_hash=result['response_hash']
        require(snapshot(Path(row['root'])/'.elide-stock')==row['artifact'],'Artifact changed during worker.');print(name+' complete',flush=True)
    verify(out,frozen);raw={(r['block'],r['arm']):read(out/f"block{r['block']:02}-{r['arm']}.stdout") for r in journal};require(len(raw)==32,'Incomplete execution.')
    critical=t7quantile(1-.05/3);comparisons={}
    for arm in ('D','V','P'):
        ratios=[raw[i,'A']['total_ns']/raw[i,arm]['total_ns'] for i in range(8)];logs=[math.log(r) for r in ratios];m=statistics.mean(logs);se=statistics.stdev(logs)/math.sqrt(8)
        comparisons[arm]={'paired_baseline_over_component_ratios':ratios,'geometric_mean_ratio':math.exp(m),'descriptive_familywise_one_sided95_bonferroni_t7_lower':math.exp(m-critical*se)}
    write(out/'results.json',{'exploratory_only':True,'http_throughput_claim':False,'formal_acceptance_claim':False,'comparisons':comparisons,'shared_baseline_comparisons_correlated':True,'critical_t7_probability':1-.05/3,'critical_t7':critical,'blocks':8,'workers':32,'cycles_per_worker':5000,'order':frozen['plan']['order'],'exclusions':0,'retries':0,'correctness':True,'response_hash':response_hash,'prepared_sha256':sha(out/'prepared.json'),'approval_sha256':sha(args.approval)})
    print('Exploratory components complete; no formal acceptance or HTTP claim.',flush=True)

if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__);sub=parser.add_subparsers(dest='action',required=True)
    for action in ('prepare','verify','measure'):
        p=sub.add_parser(action);p.add_argument('--output',required=True)
        if action=='measure':p.add_argument('--approval',required=True)
    args=parser.parse_args()
    if args.action=='prepare':prepare(args)
    elif args.action=='verify':verify(Path(args.output),read(Path(args.output)/'prepared.json'));print('Frozen inputs verified; no timing.')
    else:measure(args)
