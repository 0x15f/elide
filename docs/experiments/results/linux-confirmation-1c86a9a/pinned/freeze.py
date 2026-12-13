"""Wrap a reviewed untimed Linux preparation; this is not a candidate SDK preparer."""
import argparse,json,pathlib,os
from approval_gate import context,require,sha
from run import snapshot,verify,runtime_probe,PINNED_MODULES
BASE=pathlib.Path(__file__).resolve().parent
def freeze(preparation_path,output,environ=None):
    environ=os.environ if environ is None else environ
    require(not output.exists(),'Ready manifest exists; retain previous attempt')
    source=json.loads(preparation_path.read_text());require(source.get('status')=='UNTIMED-PREPARATION-PASS','Reviewed real untimed preparation is required')
    ctx=context(environ)
    names=['experiment_id','candidate_commit','preregistration_commit','committed_plan_path','plan_path','workflow_path','frozen_root','source_sdk_root','canonical_originals_root','canonical_fixture_workload_path','production_identity','elide_source_owners','expected_stock_owners','preparation_review']
    require(all(n in source for n in names),'Preparation fields missing')
    require(source['expected_stock_owners'] and source['elide_source_owners'],'Actual source-ownership/readiness proof missing')
    ready={n:source[n] for n in names};ready.update(schema=1,phase='PREPARED-NOT-MEASURED',github=ctx,
        plan_sha256=sha(pathlib.Path(source['plan_path'])),workflow_sha256=sha(pathlib.Path(source['workflow_path'])),runner_sha256=sha(BASE/'run.py'),
        runtime={'path':str(pathlib.Path(source['php_binary']).resolve()),'sha256':sha(pathlib.Path(source['php_binary']).resolve())},
        pinned_files={n:{'path':str(BASE/n),'sha256':sha(BASE/n)} for n in sorted(PINNED_MODULES)},inventory_roots={})
    for name,path in source['proof_files'].items():ready['pinned_files']['proof:'+name]={'path':str(pathlib.Path(path).resolve()),'sha256':sha(pathlib.Path(path))}
    ready['pinned_files']['preparation-record']={'path':str(preparation_path.resolve()),'sha256':sha(preparation_path)}
    for name,path in source['inventory_roots'].items():
        root=pathlib.Path(path).resolve();require(not output.resolve().is_relative_to(root),'Ready/result must be outside frozen roots')
        ready['inventory_roots'][name]={'path':str(root),'files':snapshot(root)}
    require(ready['inventory_roots'],'Frozen roots missing')
    ready['runtime']['probe']=runtime_probe(ready,{'PATH':environ.get('PATH','/usr/bin:/bin'),'LANG':'C.UTF-8','LC_ALL':'C.UTF-8','TZ':'UTC'})
    verify(ready,ctx)
    output.write_text(json.dumps(ready,indent=2)+'\n')
    return {'ready_sha256':sha(output),'status':'PREPARED-NOT-MEASURED','approval_file':f"benchmarks/confirmations/approvals/{ready['experiment_id']}/{ctx['run_id']}-v1.json"}
if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--preparation',type=pathlib.Path,required=True);p.add_argument('--output',type=pathlib.Path,required=True);a=p.parse_args();print(json.dumps(freeze(a.preparation.resolve(),a.output.resolve())))
