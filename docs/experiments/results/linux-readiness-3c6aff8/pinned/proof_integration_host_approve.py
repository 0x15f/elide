"""Host-only approval gate. This module cannot launch a benchmark."""
import argparse,hashlib,json,os,pathlib,sys
KEYS={'GITHUB_ACTIONS','GITHUB_REPOSITORY','GITHUB_RUN_ATTEMPT','GITHUB_RUN_ID','GITHUB_WORKFLOW_SHA','GITHUB_WORKFLOW_REF'}
def approve(protocol,ready_path,upload_path,output,environ=None,client=None):
 sys.path.insert(0,str(protocol));from approval_gate import context,sha,wait,GitHub,require
 env=os.environ if environ is None else environ;ctx=context(env);raw=ready_path.read_bytes();ready=json.loads(raw)
 require(ready['github']==ctx,'Ready workflow mismatch');output.mkdir(exist_ok=False)
 (output/'host-attempt-lock.json').write_text(json.dumps({'github':ctx,'ready_sha256':sha(ready_path)}))
 (output/'context.json').write_text(json.dumps({k:env[k] for k in KEYS}))
 upload=json.loads(upload_path.read_text());api=client
 try:
  if api is None:
   token=env.get('GH_TOKEN') or env.get('GITHUB_TOKEN');require(bool(token),'host approval token missing');api=GitHub(token)
  return wait(ready_path,ready,hashlib.sha256(raw).hexdigest(),upload,ctx,api,output/'approval-record.json')
 finally:
  if api is not None:api.close()
if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--protocol',type=pathlib.Path,required=True);p.add_argument('--ready',type=pathlib.Path,required=True);p.add_argument('--upload',type=pathlib.Path,required=True);p.add_argument('--output',type=pathlib.Path,required=True);a=p.parse_args();approve(a.protocol,a.ready,a.upload,a.output)
