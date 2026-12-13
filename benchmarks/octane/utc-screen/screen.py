import json, os, sys, math, hashlib, statistics, subprocess as sp, zipfile
from pathlib import Path
D = Path(__file__).resolve().parent
scripts = D/'source/benchmarks/octane'
sys.path.insert(0, str(scripts))
from analyze import sample
from ownership import verify
image = (D/'image').read_text().strip()
arms = ('base','utc')
sha=lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
load=lambda p: json.loads(p.read_bytes())
assert __debug__
def save(path, obj):
    with path.open('x') as f: json.dump(obj,f,indent=2)
def inspect():
    locks=[]
    proof={}
    for arm in arms:
        f=D/arm
        root=f/'apps/elide'
        build=load(root/'.elide/manifest.json')
        assert build['format']==(94 if arm=='base' else 95)
        for rel,h in build['artifacts'].items():
            assert sha(root/'.elide'/rel)==h,rel
        candidate=arm=='utc'
        assert ('framework/CarbonCreator.php' in build['artifacts']) == candidate
        origin='.elide/framework/CarbonCreator.php' if candidate else 'vendor/nesbot/carbon/src/Carbon/Traits/Creator.php'
        assert sha(root/'vendor/nesbot/carbon/src/Carbon/Traits/Creator.php')=='82eed456f63d2eee5dcf0990111daa50068f62713fa12e630b0dafa9ec13c4e5'
        assert sha(root/'vendor/laravel/octane/bin/swoole-server')=='6de7f97cde9d91f3c1558f60535b3dfcea81789bc5ce19eeb1f81662b4cc9f19'
        assert sha(root/'database/fixture.sqlite')=='293f60ba887502a478dd4bcee684f9cdfa1d6a6785dd5d7284bceedc96406d3e'
        assert sha(root/'bootstrap/ownership.php')==sha(scripts/'fixture/ownership.php')
        assert build['artifacts']['source/app/Workload.php']=='f5ea3dab1b2f5cb1cad84708a3b2a0d6faf02cef53dbb45bbeefb55e803c800a'
        dep=load(root/'composer.lock')
        dep.pop('content-hash')
        names={p['name']:p for p in dep['packages']}
        assert '0x15f/rawdog' not in names
        dist=names['0x15f/elide'].pop('dist')
        archive=f/'elide-candidate.zip'
        assert dist['reference']==(f/'commit').read_text().strip()
        assert dist['shasum']==hashlib.sha1(archive.read_bytes()).hexdigest()
        with zipfile.ZipFile(archive) as z:
            assert z.comment.decode()==dist['reference']
            for name in z.namelist():
                if not name.endswith('/') and (name.startswith(('src/', 'bin/')) or name=='composer.json'):
                    assert z.read(name)==(root/'vendor/0x15f/elide'/name).read_bytes()
        locks.append(dep)
        proof[arm]=dict(commit=dist['reference'],archive=sha(archive),manifest=sha(root/'.elide/manifest.json'),lock=sha(root/'composer.lock'),runtime=load(f/'runtime.json'),origin=origin,creator=sha(root/origin),deps=len(names)-1,compiled=build['artifacts'])
    assert locks[0]==locks[1]
    x,y=[(D/a/'apps/elide/.elide/autoload.php').read_bytes().splitlines(keepends=True) for a in arms]
    assert y[:270]+y[279:]==x and b'framework/CarbonCreator.php' in b''.join(y[270:279])
    assert {k:v for k,v in proof['base']['compiled'].items() if k!='autoload.php'}=={k:v for k,v in proof['utc']['compiled'].items() if k not in ('autoload.php','framework/CarbonCreator.php')}
    return proof
def schedule():
    for i in range(20):
        for arm in (arms if i%2==0 else arms[::-1]):yield i,arm
def check(proof,pair,arm,out,seen):
    app=D/arm/'apps/elide'
    h,g,elapsed=sample(out,'elide')
    assert h['workload_sha256']==proof[arm]['compiled']['source/app/Workload.php']
    assert g not in seen
    seen.add(g)
    report=load(out/'ownership.json')
    verified=verify(report['worker'],'elide',app,g,h['pid'])
    assert verified==report['verified_sources'] and set(verified.values())=={'compiled'}
    expected={'pid':h['pid'],'generation':g,'handled':5256,'owner':'Carbon\\CarbonImmutable','trait':'Carbon\\Traits\\Creator','file':proof[arm]['origin'],'sha256':proof[arm]['creator'],'utc_ready':True if arm=='utc' else None,'utc_primed':True if arm=='utc' else None,'excimer':False,'xdebug':False}
    actual=load(out/'creator.json')
    assert actual==expected,(actual,expected)
    return elapsed
def run():
    proof=inspect()
    c=D/'fixed'
    c.mkdir()
    save(c/'before.json',proof)
    save(c/'plan.json',dict(arms=arms,schedule=list(schedule()),count=5000,warm=256,concurrency=8,image=image,swoole='6.3.1',test='unmodified run_arm.py elide, --ownership plus identical post-client sidecar. All rows required. CPU profiling off. No retiming.',stat='geometric mean base/UTC elapsed, paired logs, two-sided 95% t(19), 1.96 lower as original. Require both lower bounds >1. Report order strata and medians.',files={p.name:sha(p) for p in [D/'witness.php',D/'screen.py',D/'immutable-utc.patch',scripts/'run_arm.py',scripts/'client.py',scripts/'ownership.py',scripts/'analyze.py',scripts/'setup.sh']}))
    seen=set()
    for i,arm in schedule():
        out=c/f'{i:02}-{arm}'
        out.mkdir()
        work=D/arm
        app=work/'apps/elide'
        assert sha(app/'database/fixture.sqlite')=='293f60ba887502a478dd4bcee684f9cdfa1d6a6785dd5d7284bceedc96406d3e'
        cmd=['docker','run','--rm','--network=none','--read-only','--tmpfs','/tmp:rw,nosuid,nodev',
             '-v',f'{work}:/work:ro','-v',f'{app}/storage:/work/apps/elide/storage',
             '-v',f'{scripts}:/scripts:ro','-v',f'{out}:/output',
             '-v',f'{D}/witness.php:/work/apps/elide/bootstrap/ownership.php:ro',
             '-v',f'{scripts}/fixture/ownership.php:/work/apps/elide/bootstrap/ownership-original.php:ro',
             image,'python3','-B','/scripts/run_arm.py','elide','/output','--ownership']
        with (out/'server.log').open('xb') as log:
            ret=sp.run(cmd,stdout=log,stderr=sp.STDOUT)
        (out/'exit').write_text(str(ret.returncode))
        ret.check_returncode()
        check(proof,i,arm,out,seen)
        print('checked',i,arm,flush=True)
    after=inspect()
    save(c/'after.json',after)
    assert proof==after
    save(c/'summary.json',replay())
def replay():
    c=D/'fixed'
    proof=inspect()
    assert proof==load(c/'before.json')==load(c/'after.json')
    seen=set()
    times={arm:[] for arm in arms}
    assert len([p for p in c.iterdir() if p.is_dir()])==40
    for i,arm in schedule():
        times[arm].append(check(proof,i,arm,c/f'{i:02}-{arm}',seen))
    logs=[math.log(a/b) for a,b in zip(*times.values(),strict=True)]
    avg=statistics.mean(logs)
    err=statistics.stdev(logs)/math.sqrt(len(logs))
    return dict(ratios=[math.exp(x) for x in logs],mean=math.exp(avg),low=math.exp(avg-2.093024054408263*err),high=math.exp(avg+2.093024054408263*err),conservative=math.exp(avg-1.96*err),baseFirst=math.exp(statistics.mean(logs[::2])),utcFirst=math.exp(statistics.mean(logs[1::2])),wins=sum(x>0 for x in logs),median_rps={a:statistics.median([5e12/d for d in t]) for a,t in times.items()})
if __name__=='__main__':
    if sys.argv[1]=='test':
        for arm,p in inspect().items():
            print(arm,p['commit'],p['origin'],p['creator'],len(p['compiled']))
    elif sys.argv[1]=='run':run()
    elif sys.argv[1]=='verify':print(json.dumps(replay(),indent=2))
