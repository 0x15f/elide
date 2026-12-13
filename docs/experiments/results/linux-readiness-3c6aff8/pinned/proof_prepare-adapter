"""Private Linux preparation. Never starts a server or measures a workload.
No work occurs at import. Operational execution requires reviewed preregistration.
"""
import argparse, hashlib, json, os, pathlib, re, shutil, subprocess, sys
BASE=pathlib.Path(__file__).resolve().parent
sys.path.insert(0,str(BASE.parent))
from approval_gate import require, sha
from canonical_regions import CANONICAL, WORKLOAD_SHA, verify as verify_regions
from patch_harness import apply
from run import FLAGS, runtime_probe, snapshot
CANDIDATE='3c6aff8e778191729673c1df6cb2bed8a51e0c8f'
HELPER_INVENTORY='docs/experiments/results/elide-60-attempt3-b4b856e-helper-proof.json'
LOCK='docs/experiments/results/kernel-b22-vs-alpha4/fixture/sdk-composer.lock'

def write(path,data):
    path.write_text(json.dumps(data,indent=2)+'\n')
def git(repo,*args):
    return subprocess.check_output(['git',*args],cwd=repo)
def exact_blob(repo,commit,path):
    require(re.fullmatch('[a-f0-9]{40}',commit) is not None,'Full Git commit required')
    return git(repo,'show',commit+':'+path)
def merge_source_owners(native,stock):
    owners={}
    for mode,value in [('native',native),('stock',stock)]:
        # PHP encodes an empty associative array as []; no other list is a map.
        if type(value) is list and not value:value={}
        require(type(value) is dict,'Malformed '+mode+' source-owner mapping')
        require(mode!='stock' or bool(value),'Stock source-owner mapping is empty')
        for name,digest in value.items():
            require(type(name) is str and re.fullmatch(r'Elide\\(?:[A-Za-z_][A-Za-z0-9_]*\\)*[A-Za-z_][A-Za-z0-9_]*',name) is not None and not name.startswith('Elide\\Generated\\'),'Malformed '+mode+' source-owner class')
            require(type(digest) is str and re.fullmatch('[a-f0-9]{64}',digest) is not None,'Malformed '+mode+' source-owner digest')
            require(name not in owners or owners[name]==digest,'Conflicting source-owner digest: '+name)
            owners[name]=digest
    return owners,sorted(stock)
def locked_packages(lock):
    packages=lock['packages']+lock.get('packages-dev',[])
    require(len({p['name'] for p in packages})==len(packages),'Duplicate locked dependency')
    framework=[p for p in packages if p['name']=='laravel/framework']
    require(len(framework)==1 and framework[0]['version']=='v13.46.0','Canonical Laravel13.46 lock required')
    for package in packages:
        require(package.get('dist',{}).get('type')=='zip' and package['dist'].get('reference'),'Locked dependency DIST reference missing')
    return packages

def consumer_manifest(candidate_metadata,packages,archive,candidate):
    package={k:v for k,v in candidate_metadata.items() if k in ['name','description','type','license','require','autoload','bin','suggest']}
    package.update(version='dev-linux-confirmation',dist={'type':'zip','url':archive.as_uri(),'reference':candidate,'shasum':hashlib.sha1(archive.read_bytes()).hexdigest()})
    require(package['name']=='0x15f/elide','Unexpected package name')
    # Closed package universe; Composer creates and verifies its own consumer lock.
    return {'name':'elide-public/synthetic-confirmation','require':{**{p['name']:p['version'] for p in packages},package['name']:package['version']},
        'repositories':[{'type':'package','package':[package,*packages]},{'packagist.org':False}],
        'config':{'allow-plugins':{},'sort-packages':True},'minimum-stability':'dev','prefer-stable':True}

def clockless(source):
    require(source.count('echo json_encode(')==1,'Worker report anchor changed')
    head=source[:source.index('echo json_encode(')]
    count=head.count('hrtime(true)');require(count==8,'Canonical worker clock count changed')
    head=head.replace('hrtime(true)','0')
    # Zero measured samples; original cold+1024 warmup cycles and DI assertions remain.
    report="""echo json_encode(['functional_preflight'=>true,'timing_executed'=>false,'measured_cycles'=>0,'clockless_cycles_verified'=>1025,'mode'=>$mode,'php'=>PHP_VERSION,'laravel'=>\\Composer\\InstalledVersions::getPrettyVersion('laravel/framework'),'constructor_ready'=>$constructorReady,'method_ready'=>$methodReady,'graph_ready'=>$graphReady,'validation_success_ready'=>$validationReady,'validation_results_ready'=>$validationResultsReady,'formal_startup'=>$formalProof,'response_hash'=>hash_final($hash)],JSON_THROW_ON_ERROR);\n"""
    result=head+report
    require('hrtime' not in result,'Clock remains in functional derivative')
    return result,{'input_sha256':hashlib.sha256(source.encode()).hexdigest(),'output_sha256':hashlib.sha256(result.encode()).hexdigest(),'clock_reads_replaced':count,'measured_sample_count':0,'changes':['all eight hrtime(true) reads replaced with integer0','metrics report replaced by functional proof; no timing arithmetic evaluated']}

def run(command,cwd,env,proof,label):
    p=subprocess.run(command,cwd=cwd,env=env,capture_output=True,timeout=900)
    (proof/(label+'.stdout')).write_bytes(p.stdout);(proof/(label+'.stderr')).write_bytes(p.stderr)
    write(proof/(label+'.command.json'),{'command':command,'exit':p.returncode})
    require(p.returncode==0,label+' failed; retained attempt must not be overwritten')
    return p

def main(a):
    root=a.output.resolve();require(not root.exists(),'Retain previous preparation; output must be new')
    require(re.fullmatch(r'/[A-Za-z0-9_./-]+',str(root)) is not None,'Safe absolute Linux output path required')
    root.mkdir(parents=True);proof=root/'proof';proof.mkdir();consumer=root/'frozen';consumer.mkdir();originals=root/'originals';originals.mkdir()
    env={'PATH':os.environ.get('PATH','/usr/bin:/bin'),'HOME':str(root/'home'),'TMPDIR':str(root/'fixtures'),'LANG':'C.UTF-8','LC_ALL':'C.UTF-8','TZ':'UTC','COMPOSER_HOME':str(root/'composer-home'),'COMPOSER_CACHE_DIR':str(root/'composer-cache'),'COMPOSER_NO_INTERACTION':'1'}
    for name in ['home','fixtures','composer-home','composer-cache']:(root/name).mkdir()
    require(a.php.is_file() and a.composer.is_file(),'Pinned PHP/Composer paths required')
    require(sha(a.composer)==a.composer_sha256,'Composer PHAR hash mismatch')
    runtime=runtime_probe({'runtime':{'path':str(a.php)}},env);write(proof/'runtime.json',runtime)
    rp=run([str(a.php),*FLAGS,str(BASE/'runtime-inventory.php')],root,env,proof,'runtime-inventory')
    require(not rp.stderr,'Runtime inventory diagnostics');runtime_files=json.loads(rp.stdout)['runtime_files']
    libraries={}
    for path in runtime_files:
        if path.endswith('.so') or pathlib.Path(path).resolve()==a.php.resolve():
            lp=run(['ldd',path],root,env,proof,'ldd-'+hashlib.sha256(path.encode()).hexdigest()[:16])
            for library in re.findall(r'(?<![A-Za-z0-9_])(/[A-Za-z0-9_./+-]+)',lp.stdout.decode()):
                resolved=pathlib.Path(library).resolve();require(resolved.is_file(),'Runtime shared library missing');libraries[str(resolved)]=sha(resolved)
    write(proof/'runtime-shared-libraries.json',libraries)
    require(os.environ.get('ImageVersion') and os.environ.get('ImageOS'),'Actions runner image identity missing')
    shutil.copyfile('/etc/os-release',proof/'os-release')
    repo=a.checkout.resolve();candidate=a.candidate
    require(candidate==CANDIDATE,'Candidate not yet source-reviewed by this adapter revision')
    require(git(repo,'diff','--name-only',candidate,a.preregistration,'--','src','bin','benchmarks','composer.json').strip()==b'','Preregistration changes measured source')
    plan=exact_blob(repo,a.preregistration,a.plan_path);(proof/'plan.json').write_bytes(plan)
    workflow=exact_blob(repo,a.preregistration,a.workflow_path);(proof/'workflow.yml').write_bytes(workflow)
    metadata=json.loads(exact_blob(repo,candidate,'composer.json'))
    canonical_lock=exact_blob(repo,candidate,LOCK);(proof/'canonical-sdk-composer.lock').write_bytes(canonical_lock)
    require(sha(proof/'canonical-sdk-composer.lock')=='65c15211a471d3eea56882d3f72739194a2848d845f32d9e74a9008f363e31e7','Canonical86-package dependency lock identity changed')
    packages=locked_packages(json.loads(canonical_lock))
    (proof/'canonical-helper37.json').write_bytes(exact_blob(repo,candidate,HELPER_INVENTORY))
    require(sha(proof/'canonical-helper37.json')=='b00f0b34d5fbf3779abc673e15ad2fe91934d25d0a8b577cc40cfc2625b3f6c8','Historical helper37 proof identity changed')
    archive=root/'candidate.zip'
    run(['git','archive','--format=zip','--output='+str(archive),candidate],repo,env,proof,'candidate-archive')
    write(consumer/'composer.json',consumer_manifest(metadata,packages,archive,candidate))
    run([str(a.php),str(a.composer),'update','--prefer-dist','--no-scripts','--no-plugins','--no-progress','--no-interaction'],consumer,env,proof,'composer-dist-install')
    require(not list((consumer/'vendor').rglob('.git')),'VCS checkout in DIST consumer')
    installed=json.loads((consumer/'composer.lock').read_text())
    actual={p['name']:p for p in installed['packages']};require(set(actual)=={p['name'] for p in packages}|{'0x15f/elide'},'Dependency package set changed')
    for p in packages:
        q=actual[p['name']]
        require(q['version']==p['version'] and q.get('dist')==p.get('dist') and q.get('source')==p.get('source'),'Dependency version/reference changed: '+p['name'])
    sdk=consumer/'vendor/0x15f/elide';identity={}
    for name in git(repo,'ls-tree','-r','--name-only',candidate,'--','src','bin','composer.json').decode().splitlines():
        target=sdk/name;require(target.is_file() and target.read_bytes()==exact_blob(repo,candidate,name),'Installed candidate production mismatch: '+name);identity[name]=str(target)
    for name,h in CANONICAL.items():
        source=a.originals/name;require(sha(source)==h,'Canonical original mismatch');shutil.copyfile(source,originals/name)
    workload=a.originals/'Workload.php';require(sha(workload)==WORKLOAD_SHA,'Canonical workload mismatch');shutil.copyfile(workload,originals/'Workload.php')
    apply(originals,consumer/'benchmarks',str(sdk))
    exported=run([str(a.php),*FLAGS,str(consumer/'benchmarks/application.php'),'--cached-graphs','--export-fixture'],consumer,env,proof,'canonical-reference-export')
    require(not exported.stderr,'Reference export diagnostics')
    fixture=pathlib.Path(exported.stdout.decode().strip()).resolve();require(fixture.parent==root/'fixtures' and fixture.is_dir(),'Reference fixture escaped owned directory')
    require(sha(fixture/'app/Workload.php')==WORKLOAD_SHA,'Exported workload changed')
    worker,adaptation=clockless((fixture/'run.php').read_text());(fixture/'clockless.php').write_text(worker);write(proof/'clockless-adaptation.json',adaptation)
    rows={}
    for mode in ['native','stock']:
        p=run([str(a.php),*FLAGS,str(fixture/'clockless.php'),mode,'measure','constructors','graphs','cached','0'],consumer,env,proof,'clockless-'+mode)
        require(not p.stderr,'Clockless diagnostics');data=json.loads(p.stdout)
        require(data['timing_executed'] is False and data['measured_cycles']==0 and data['clockless_cycles_verified']==1025,'Clockless proof invalid')
        require(data['php']=='8.5.13' and data['laravel']=='v13.46.0','Runtime/dependency mismatch')
        if mode=='stock':require(all(data[k] is True for k in ['constructor_ready','method_ready','graph_ready','validation_success_ready','validation_results_ready']),'Stock readiness missing')
        rows[mode]=data
    require(rows['native']['response_hash']==rows['stock']['response_hash'],'Native/stock response streams differ')
    helper=run([str(a.php),*FLAGS,str(BASE/'helper-proof.php'),str(consumer),str(fixture),str(proof),str(proof/'canonical-helper37.json')],consumer,env,proof,'helper37')
    require(not helper.stderr,'Helper proof diagnostics');hp=json.loads(helper.stdout);require(hp['helper_count']==37 and hp['all_lowercase_fullname_literals'] is True,'Helper37 proof missing')
    source_owners,expected_stock_owners=merge_source_owners(rows['native']['formal_startup']['frozen_elide_owners'],rows['stock']['formal_startup']['frozen_elide_owners'])
    record={'status':'UNTIMED-PREPARATION-PASS','experiment_id':a.experiment,'candidate_commit':candidate,'preregistration_commit':a.preregistration,'committed_plan_path':a.plan_path,'plan_path':str(proof/'plan.json'),'workflow_path':str(proof/'workflow.yml'),'frozen_root':str(consumer),'source_sdk_root':str(sdk),'canonical_originals_root':str(originals),'canonical_fixture_workload_path':str(fixture/'app/Workload.php'),'production_identity':{'git_root':str(repo),'files':identity},'elide_source_owners':source_owners,'expected_stock_owners':expected_stock_owners,'preparation_review':{'canonical_regions_verified':True,'native_and_stock_clockless_pass':True,'helper37_pass':True},'php_binary':str(a.php),'proof_files':{},'inventory_roots':{'consumer':str(consumer),'reference-fixture':str(fixture),'canonical-originals':str(originals)},'actual_timed_artifacts':'NOT YET GENERATED; generated only after separate approval and independently witnessed/retained','timing_executed':False}
    verify_regions(record)
    write(proof/'preparation-inputs.json',{'candidate':candidate,'composer_phar_sha256':sha(a.composer),'composer_phar_path':str(a.composer),'adapter_sha256':sha(pathlib.Path(__file__)),'helper_proof_sha256':sha(BASE/'helper-proof.php'),'runner_image_version':os.environ.get('ImageVersion'),'runner_image_os':os.environ.get('ImageOS'),'canonical_lock_sha256':sha(proof/'canonical-sdk-composer.lock'),'consumer_lock_sha256':sha(consumer/'composer.lock'),'reference_artifacts':snapshot(fixture/'.elide-stock')})
    record['proof_files']={p.name:str(p) for p in proof.iterdir() if p.is_file()}
    record['proof_files'].update({'runtime-input:'+path:path for path in runtime_files})
    record['proof_files'].update({'runtime-library:'+path:path for path in libraries})
    record['proof_files'].update({'prepare-adapter':str(pathlib.Path(__file__).resolve()),'helper37-adapter':str(BASE/'helper-proof.php'),'original-helper37-adapter':str(BASE/'helper-proof-original.php'),'composer-phar':str(a.composer.resolve()),'candidate-dist-zip':str(archive),'runtime-inventory-adapter':str(BASE/'runtime-inventory.php')})
    write(root/'preparation.json',record)
    print(json.dumps({'status':record['status'],'preparation':str(root/'preparation.json'),'timing_executed':False}))

def parser():
    p=argparse.ArgumentParser(description=__doc__)
    for name in ['checkout','originals','output','php','composer']:p.add_argument('--'+name,type=pathlib.Path,required=True)
    for name in ['preregistration','plan-path','workflow-path','composer-sha256','experiment']:p.add_argument('--'+name,required=True)
    p.add_argument('--candidate',default=CANDIDATE);return p
if __name__=='__main__':main(parser().parse_args())
