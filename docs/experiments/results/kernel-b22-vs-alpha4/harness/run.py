#!/usr/bin/env python3
"""PRIVATE exploratory preparation/runner. No operations occur on import."""
from pathlib import Path
import argparse, datetime, hashlib, json, math, shutil, statistics, subprocess
BASE = Path(__file__).resolve().parent
REPO = Path('@REPOSITORY_ROOT@')
FIXTURE = Path('@CANONICAL_FIXTURE@')
BASELINE = 'e799701a4302d696768024b88521693a0abcafbc'
FLAGS = ['-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0', '-d', 'opcache.jit=tracing', '-d', 'opcache.jit_buffer_size=64M']

def sha(p): return hashlib.sha256(Path(p).read_bytes()).hexdigest()
def snapshot(root):
    root = Path(root)
    return {str(p.relative_to(root)): sha(p) for p in sorted(root.rglob('*')) if p.is_file()}
def production(root):
    root = Path(root)
    return {**{'src/'+p: h for p,h in snapshot(root/'src').items()}, **{'bin/'+p: h for p,h in snapshot(root/'bin').items()}, 'composer.json':sha(root/'composer.json')}
def write(p, value): Path(p).write_text(json.dumps(value, indent=2)+'\n')
def read(p): return json.loads(Path(p).read_text())
def now(): return datetime.datetime.now(datetime.timezone.utc).isoformat()
def pins(): return {n:sha(BASE/n) for n in ('plan.json','run.py','worker.php','prepare.php','harness-adaptation.json','readiness-no-clock.php','no-clock-adaptation.json')}
def require(condition, message):
    if not condition: raise RuntimeError(message)
def prepare(args):
    out = Path(args.output).resolve()
    require(not out.exists(), 'Output must be absent; failed preparation is never overwritten.')
    out.mkdir(parents=True)
    plan = read(BASE/'plan.json')
    roots = {'A':Path(args.baseline_sdk).resolve(), 'B':Path(args.candidate_sdk).resolve()}
    require(roots['A'] != roots['B'], 'Distinct frozen SDK roots required.')
    # Baseline production must be exact commit bytes, not a current mutable checkout.
    entries = subprocess.check_output(['git','ls-tree','-r','--name-only',BASELINE,'--','src','bin','composer.json'], cwd=REPO).decode().splitlines()
    expected = {n:hashlib.sha256(subprocess.check_output(['git','show',BASELINE+':'+n],cwd=REPO)).hexdigest() for n in entries}
    require(production(roots['A']) == expected, 'Baseline differs from exact e799701 production.')
    sdk_pins = {}
    for arm, root in roots.items():
        require((root/'vendor/autoload.php').is_file(), 'Each SDK requires its own frozen Composer dependency tree.')
        sdk_pins[arm] = {'root':str(root),'production':production(root),'vendor':snapshot(root/'vendor'),'composer_lock_sha256':sha(root/'composer.lock')}
    require(sdk_pins['A']['composer_lock_sha256'] == sdk_pins['B']['composer_lock_sha256'], 'Dependency lock differs; stop and review protocol.')
    require(sdk_pins['A']['vendor'] == sdk_pins['B']['vendor'], 'Frozen dependency trees differ; stop and review protocol.')
    candidate_digest = hashlib.sha256(json.dumps(sdk_pins['B']['production'],sort_keys=True,separators=(',',':')).encode()).hexdigest()
    require(plan.get('status') == 'FROZEN-FOR-PREPARATION' and plan.get('candidate_production_manifest_sha256') == candidate_digest, 'Draft or unpinned candidate; root must freeze the concrete source manifest before preparation.')
    require(sdk_pins['A']['production'] != sdk_pins['B']['production'], 'Candidate is unchanged.')
    rows = []
    for pair in range(8):
        for arm in ('A','B'):
            name = f'pair{pair:02}-{arm}'; root = out/name
            shutil.copytree(FIXTURE, root, ignore=shutil.ignore_patterns('.elide*','run.php','readiness-no-clock.php','vendor'))
            (root/'vendor').mkdir()
            loader = '<?php require_once '+json.dumps(str(roots[arm]/'vendor/autoload.php'))+"; spl_autoload_register(static function ($class) { if (str_starts_with($class, 'ApplicationBenchmark\\\\')) { require_once __DIR__.'/../app/Workload.php'; } });"
            (root/'vendor/autoload.php').write_text(loader)
            shutil.copy2(BASE/'worker.php',root/'worker.php')
            command = [plan['php'],str(BASE/'prepare.php'),str(root)]
            proc = subprocess.run(command,capture_output=True)
            (out/(name+'-prepare.stdout')).write_bytes(proc.stdout); (out/(name+'-prepare.stderr')).write_bytes(proc.stderr)
            require(proc.returncode == 0, f'{name} preparation failed; raw files retained.')
            row = {'pair':pair,'arm':arm,'root':str(root),'artifact':snapshot(root/'.elide-stock'), 'inputs':{n:sha(root/n) for n in ('app/Workload.php','composer.json','vendor/autoload.php','worker.php')}, 'bootstrap':snapshot(root/'bootstrap')}
            rows.append(row)
    require(len({r['inputs']['app/Workload.php'] for r in rows}) == 1, 'Workload changed across arms.')
    frozen = {'schema':1,'phase':'PREPARED-NOT-MEASURED','prepared_at':now(),'plan':plan,'script_pins':pins(),'php_binary_sha256':sha(Path(plan['php']).resolve()),'sdk':sdk_pins,'workers':rows,'fixture_workload_sha256':sha(FIXTURE/'app/Workload.php')}
    write(out/'prepared.json',frozen)
    print('Prepared only; root approval bound to prepared.json and plan/script hashes is still required.')

def verify(out, frozen):
    require(pins() == frozen['script_pins'] and read(BASE/'plan.json') == frozen['plan'], 'Plan or script changed.')
    candidate_digest = hashlib.sha256(json.dumps(frozen['sdk']['B']['production'],sort_keys=True,separators=(',',':')).encode()).hexdigest()
    require(frozen['plan'].get('status') == 'FROZEN-FOR-PREPARATION' and frozen['plan'].get('candidate_production_manifest_sha256') == candidate_digest, 'Draft or unpinned prepared candidate.')
    require(sha(Path(frozen['plan']['php']).resolve()) == frozen['php_binary_sha256'], 'PHP binary changed.')
    for entry in frozen['sdk'].values():
        root = Path(entry['root'])
        require(production(root)==entry['production'] and snapshot(root/'vendor')==entry['vendor'] and sha(root/'composer.lock')==entry['composer_lock_sha256'],'Frozen SDK or dependencies changed.')
    for row in frozen['workers']:
        root=Path(row['root'])
        require(snapshot(root/'.elide-stock')==row['artifact'],'Artifact changed.')
        require(all(sha(root/n)==h for n,h in row['inputs'].items()) and snapshot(root/'bootstrap')==row['bootstrap'],'Fixture input changed.')

def measure(args):
    out=Path(args.output).resolve(); frozen=read(out/'prepared.json'); approval=read(args.approval)
    require(not (out/'execution.json').exists(),'One execution only; retain prior attempt, no automatic retry.')
    require(approval.get('status')=='ROOT-APPROVED' and approval.get('prepared_sha256')==sha(out/'prepared.json') and approval.get('script_pins')==pins(),'Missing exact post-freeze root approval.')
    require(approval.get('quiet_slot_audit_sha256') and approval.get('candidate_review_sha256'),'Concrete quiet-slot audit and candidate review digests required.')
    verify(out,frozen)
    journal=[]; write(out/'execution.json',journal)
    reference_response_hash = None
    for pair, order in enumerate(['AB','BA']*4):
        for arm in order:
            row=next(r for r in frozen['workers'] if r['pair']==pair and r['arm']==arm); name=f'pair{pair:02}-{arm}'
            command=[frozen['plan']['php'],*FLAGS,str(Path(row['root'])/'worker.php'),'stock','full','native','graphs','transient','5000',frozen['sdk'][arm]['root']]
            event={'pair':pair,'arm':arm,'started_at':now(),'command':command,'status':'STARTED'}; journal.append(event);write(out/'execution.json',journal)
            try:
                proc=subprocess.run(command,capture_output=True,timeout=300)
                stdout,stderr,code=proc.stdout,proc.stderr,proc.returncode
            except subprocess.TimeoutExpired as error:
                stdout,stderr,code=error.stdout or b'',error.stderr or b'',None
            (out/(name+'.stdout')).write_bytes(stdout);(out/(name+'.stderr')).write_bytes(stderr)
            event.update(ended_at=now(),exit_code=code,stdout_sha256=sha(out/(name+'.stdout')),stderr_sha256=sha(out/(name+'.stderr')),status='EXITED' if code is not None else 'TIMEOUT');write(out/'execution.json',journal)
            require(code==0 and stderr==b'',f'{name} failed; no retry/exclusion permitted.')
            result=json.loads(stdout)
            readiness_keys = {'constructors','methods','graphs','callback','validation_paths5','eight_method_cases'}
            require(result['requests']==5000 and result['warmup_cycles']==1024 and result['correctness'] is True and set(result['readiness'])==readiness_keys and all(value is True for value in result['readiness'].values()),'Correctness/readiness failed.')
            require(result['php']=='8.5.13' and result['laravel']=='v13.46.0' and len(result['samples_ns'])==5000,'Runtime/sample count mismatch.')
            require(all(type(t) is int and t>0 for t in result['samples_ns']) and sum(result['samples_ns'])==result['total_ns'],'Invalid elapsed samples.')
            require(reference_response_hash is None or result['response_hash']==reference_response_hash,'Response hashes differ; no further worker may run.')
            reference_response_hash = result['response_hash']
            require(snapshot(Path(row['root'])/'.elide-stock')==row['artifact'],'Artifact changed during worker.')
            print(name+' complete',flush=True)
    verify(out,frozen)
    results={(e['pair'],e['arm']):read(out/f"pair{e['pair']:02}-{e['arm']}.stdout") for e in journal}
    require(len(results)==16 and len({r['response_hash'] for r in results.values()})==1,'Incomplete or nonmatching results.')
    ratios=[results[i,'A']['total_ns']/results[i,'B']['total_ns'] for i in range(8)]; logs=[math.log(r) for r in ratios]; mean=statistics.mean(logs); se=statistics.stdev(logs)/math.sqrt(8)
    write(out/'results.json',{'exploratory_only':True,'http_throughput_claim':False,'formal_acceptance_claim':False,'paired_ratios':ratios,'geometric_mean_ratio':math.exp(mean),'descriptive_one_sided95_t7_lower':math.exp(mean-1.894578605*se),'descriptive_two_sided95_t7_interval':[math.exp(mean-2.364624252*se),math.exp(mean+2.364624252*se)],'pairs':8,'cycles_per_worker':5000,'order':['AB','BA']*4,'exclusions':0,'retries':0,'correctness':True,'response_hash':next(iter(results.values()))['response_hash'],'prepared_sha256':sha(out/'prepared.json'),'approval_sha256':sha(args.approval)})
    print('Exploratory complete; no HTTP or 60% acceptance claim.')

if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__); sub=parser.add_subparsers(dest='action',required=True)
    p=sub.add_parser('prepare');p.add_argument('--baseline-sdk',required=True);p.add_argument('--candidate-sdk',required=True);p.add_argument('--output',required=True)
    p=sub.add_parser('measure');p.add_argument('--output',required=True);p.add_argument('--approval',required=True)
    p=sub.add_parser('verify');p.add_argument('--output',required=True)
    args=parser.parse_args()
    if args.action=='prepare':prepare(args)
    elif args.action=='measure':measure(args)
    else: verify(Path(args.output),read(Path(args.output)/'prepared.json'));print('Frozen inputs verified; no timing.')
