"""Host orchestrator for an explicitly prepared confirmation session.
SOURCE ONLY until independently reviewed/published/root-approved. No image build.
"""
import argparse,hashlib,json,pathlib
from launcher import Runtime,need
from host_approve import approve
from evidence_plan import make,copy,failed_plan,add_results

def run(config,invoke=None,approve_fn=approve):
 c=json.loads(pathlib.Path(config).read_text());need(c.get('mode')=='confirm','explicit confirmation mode required')
 work=pathlib.Path(c['work']);destination=pathlib.Path(c['export']);need(destination.is_absolute() and not destination.resolve().is_relative_to(work.resolve()),'export must be absolute and outside work');session=json.loads((work/'runtime-session.json').read_text());ready=work/'ready.json';runtime=Runtime(work,c['image_id'],c['metadata']['GITHUB_RUN_ID'],1,invoke);runtime.cid=session['cid']
 need(session['name']==runtime.name and session['image_id']==runtime.image,'session identity mismatch')
 need(hashlib.sha256(ready.read_bytes()).hexdigest()==session['ready_sha256'],'prepared ready bytes changed')
 protocol=pathlib.Path(c['protocol']);integration=pathlib.Path(c['integration']);failure=None
 try:
  runtime.inspect()
  ready_data=json.loads(ready.read_text())
  for row in ready_data['pinned_files'].values():
   p=pathlib.Path(row['path'])
   if p.is_relative_to(work):need(not p.is_symlink() and hashlib.sha256(p.read_bytes()).hexdigest()==row['sha256'],'frozen protocol input changed')
  need(protocol.resolve()==pathlib.Path(ready_data['pinned_files']['run.py']['path']).parent.resolve(),'protocol path mismatch')
  # ONLY the host approval component reads host token env. Its client is closed
  # on success/failure before any container stage or network detachment.
  approve_fn(protocol,ready,work/'upload.json',work/'approval-host')
  runtime.disconnect();attest=runtime.assert_isolated();attest['host_owned_path_processes']=runtime.host_owned_processes();(work/'isolation.json').write_text(json.dumps(attest,indent=2)+'\n')
  runtime.assert_isolated()
  runtime.exec(['python3',str(integration/'container_execute.py'),'--protocol',str(protocol),'--ready',str(ready),'--upload',str(work/'upload.json'),'--approval-record',str(work/'approval-host/approval-record.json'),'--context',str(work/'approval-host/context.json'),'--attestation',str(work/'isolation.json'),'--output',str(work/'result')])
  runtime.assert_isolated();runtime.host_owned_processes()
 except BaseException as e:failure=e
 finally:
  try:runtime.cleanup()
  except BaseException as e:
   if failure is None:failure=e
  # Evidence remains even on export failure; never erase work/partial records.
  (work/'confirmation-host-status.json').write_text(json.dumps({'status':'FAILED_RETAINED' if failure else 'COMPLETE_AUDIT_REQUIRED','failure_type':type(failure).__name__ if failure else None},indent=2)+'\n')
 plan=failed_plan(work) if failure else make(work,ready)
 add_results(plan,work)
 for name in ['isolation.json','upload.json','approval-host/approval-record.json','approval-host/context.json','confirmation-host-status.json']:
  p=work/name
  if p.is_file():plan['proof/host/'+name]={'source':str(p),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
 copy(plan,pathlib.Path(c['export']))
 if failure:raise failure
 return {'status':'COMPLETE_AUDIT_REQUIRED','work':str(work)}
if __name__=='__main__':
 import signal
 def cancelled(signum,frame):raise KeyboardInterrupt('signal '+str(signum))
 signal.signal(signal.SIGTERM,cancelled);signal.signal(signal.SIGINT,cancelled)
 p=argparse.ArgumentParser();p.add_argument('--config',type=pathlib.Path,required=True);a=p.parse_args();print(json.dumps(run(a.config)))
