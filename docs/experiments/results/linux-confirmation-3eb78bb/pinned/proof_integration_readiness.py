"""Readiness-only orchestrator: never approval-polls or invokes timed entrypoints.
Requires prebuilt reviewed immutable image and prepared public source inputs.
"""
import argparse,hashlib,json,pathlib,sys
from launcher import Runtime,need
from evidence_plan import make,copy,failed_plan

def digest(p):return hashlib.sha256(pathlib.Path(p).read_bytes()).hexdigest()
def run(config,invoke=None):
 c=json.loads(pathlib.Path(config).read_text());need(c.get('mode','readiness') in {'readiness','prepare-confirm'},'unsupported preparation mode');confirm=c.get('mode')=='prepare-confirm'
 work=pathlib.Path(c['work']);need(work.is_absolute() and work.is_dir(),'owned prepared work directory missing')
 destination=pathlib.Path(c['export']);need(destination.is_absolute() and not destination.resolve().is_relative_to(work.resolve()),'export must be absolute and outside work')
 # Every input is an owned path below the ONE same-absolute-path mount.
 paths={}
 for key in ['protocol','adapter','checkout','originals','composer','integration']:
  p=pathlib.Path(c[key]);need(p.is_absolute() and p.resolve().is_relative_to(work.resolve()) and not p.is_symlink(),'input escapes work mount');paths[key]=p
 need(digest(paths['composer'])==c['composer_sha256'],'Composer mismatch')
 runtime=Runtime(work,c['image_id'],c['metadata']['GITHUB_RUN_ID'],1,invoke)
 output=work/'preparation';ready=work/'ready.json';failure=None
 try:
  image=json.loads(runtime.call(['image','inspect',c['image_id']]))
  need(len(image)==1 and image[0]['Id']==c['image_id'] and image[0]['Os']=='linux' and image[0]['Architecture']=='amd64','actual image/platform mismatch')
  need(digest(paths['integration']/'Dockerfile.prototype')==c['dockerfile_sha256'],'reviewed Dockerfile changed')
  # Image inventory supplied by explicit build step; bind it to actual image ID
  # and Dockerfile bytes. No mutable tag, pull, build or install is implicit here.
  inventory=json.loads((work/'image-inventory.json').read_text())
  need(inventory['image_id']==c['image_id'] and inventory['dockerfile_sha256']==c['dockerfile_sha256'],'derived image inventory mismatch')
  need(inventory['base_child_digest']=='sha256:feab1da432e89e2de60c795400be1f4b00d6bc76f50c79c0692c186fa3cce0b1','base mismatch')
  need(inventory['build_log_sha256']==digest(work/'image-build.log'),'build log changed')
  need(inventory['image_inspection']['Id']==c['image_id'],'image config inventory mismatch')
  need(inventory['image_config_sha256']==hashlib.sha256(json.dumps(image[0],sort_keys=True,separators=(',',':')).encode()).hexdigest(),'actual image configuration changed')
  runtime.create()
  package_bytes=runtime.exec(['cat','/usr/local/share/elide-dpkg.tsv']).encode()
  package_sha=hashlib.sha256(package_bytes).hexdigest()
  if inventory.get('packages_sha256') is not None:need(package_sha==inventory['packages_sha256'],'actual derived package list changed')
  inventory['packages_sha256']=package_sha;inventory['packages_observed_in_exact_image']=True
  (work/'image-packages.tsv').write_bytes(package_bytes)
  (work/'image-inventory.json').write_text(json.dumps(inventory,indent=2)+'\n')
  runtime.exec(['python3',str(paths['adapter']/'prepare-linux.py'),'--checkout',str(paths['checkout']),'--originals',str(paths['originals']),'--output',str(output),'--php','/usr/local/bin/php','--composer',str(paths['composer']),'--composer-sha256',c['composer_sha256'],'--preregistration',c['preregistration'],'--plan-path',c['plan_path'],'--workflow-path',c['workflow_path'],'--experiment',c['experiment'],'--candidate',c['candidate']],c['metadata'])
  runtime.exec(['python3',str(paths['integration']/'seal_preparation.py'),'--preparation',str(output/'preparation.json'),'--integration',str(paths['integration']),'--inventory',str(work/'image-inventory.json')],c['metadata'])
  runtime.exec(['python3',str(paths['protocol']/'freeze.py'),'--preparation',str(output/'preparation.json'),'--output',str(ready)],c['metadata'])
  # This entry never transitions to approval or timers, even if config contains
  # additional fields. Containers are always removed after readiness.
 except BaseException as e:failure=e
 finally:
  try:
   if failure is not None or not confirm:runtime.cleanup()
  except BaseException as e:
   if failure is None:failure=e
  status={'mode':c.get('mode','readiness'),'timing_started':False,'approval_polled':False,'status':'FAILED_RETAINED' if failure else 'PREPARED-NOT-MEASURED','failure_type':type(failure).__name__ if failure else None}
  (work/'readiness-status.json').write_text(json.dumps(status,indent=2)+'\n')
 if not failure:
  if confirm:(work/'runtime-session.json').write_text(json.dumps({'cid':runtime.cid,'image_id':runtime.image,'ready_sha256':digest(ready),'name':runtime.name},indent=2)+'\n')
  try:
   plan=make(work,ready);(work/'evidence-plan.json').write_text(json.dumps(plan,indent=2)+'\n');copy(plan,pathlib.Path(c['export']))
  except BaseException:
   if confirm:runtime.cleanup()
   raise
 if failure:
  plan=failed_plan(work);(work/'evidence-plan-failed.json').write_text(json.dumps(plan,indent=2)+'\n')
  if c.get('export') and not pathlib.Path(c['export']).exists():copy(plan,pathlib.Path(c['export']))
  raise failure
 return status
if __name__=='__main__':
 import signal
 def cancelled(signum,frame):raise KeyboardInterrupt('signal '+str(signum))
 signal.signal(signal.SIGTERM,cancelled);signal.signal(signal.SIGINT,cancelled)
 p=argparse.ArgumentParser();p.add_argument('--config',type=pathlib.Path,required=True);a=p.parse_args();print(json.dumps(run(a.config)))
