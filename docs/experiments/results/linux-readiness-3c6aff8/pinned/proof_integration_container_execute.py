"""Container offline approved execution: no API client, token, or polling path.
Not operationally approved; original runner byte/timing regions stay untouched.
"""
import argparse,datetime,hashlib,json,os,pathlib,sys

def network_snapshot():
 interfaces=sorted(p.name for p in pathlib.Path('/sys/class/net').iterdir())
 if interfaces!=['lo']:raise RuntimeError('isolated runtime must expose loopback only')
 routes=pathlib.Path('/proc/net/route').read_text().splitlines()[1:]
 if any(x.strip() and x.split()[0]!='lo' for x in routes):raise RuntimeError('external IPv4 route')
 ipv6=pathlib.Path('/proc/net/ipv6_route')
 if ipv6.exists() and any(x.strip() and x.split()[-1]!='lo' for x in ipv6.read_text().splitlines()):raise RuntimeError('external IPv6 route')
 return {'interfaces':interfaces,'external_routes':False}

def quiet_container(ready):
 network=network_snapshot();allowed={os.getpid(),1};pid=os.getpid()
 while pid>1:
  try:
   line=pathlib.Path('/proc/'+str(pid)+'/stat').read_text();pid=int(line[line.rfind(')')+2:].split()[1]);allowed.add(pid)
  except (OSError,ValueError,IndexError):break
 supervisor=pathlib.Path('/proc/1/cmdline').read_bytes()
 expected=b'python3\0-c\0import time; time.sleep(14400)\0'
 if supervisor!=expected:raise RuntimeError('unexpected PID1 supervisor')
 unexpected=[]
 for p in pathlib.Path('/proc').iterdir():
  if p.name.isdigit() and int(p.name) not in allowed:
   try:
    if (p/'cmdline').read_bytes():unexpected.append(int(p.name))
   except FileNotFoundError:pass
 if unexpected:raise RuntimeError('other processes in runtime namespace')
 return {'pass':True,'scope':'Owned isolated container only; host exact-CID quiet attestation separate','network':network,'unexpected_pids':unexpected}

class Offline:
 def close(self):pass

def execute(protocol,ready,upload,approval_record,context_path,attestation,output):
 if any('TOKEN' in k.upper() or k.startswith('ACTIONS_') for k in os.environ):raise RuntimeError('credential environment forbidden')
 sys.path.insert(0,str(protocol));import run
 from approval_gate import validate,context,sha,require
 env=json.loads(context_path.read_text());ctx=context(env);record=json.loads(approval_record.read_text());approved_sha=sha(approval_record)
 proof=json.loads(attestation.read_text());require(proof.get('networks')=={} and proof.get('cid') and proof.get('image_id'),'host isolation proof missing')
 network_snapshot()
 def offline_wait(rp,r,initial,up,c,client,dest):
  require(sha(approval_record)==approved_sha,'approval record changed');require(record['status']=='ROOT-APPROVAL-VALIDATED','approval status invalid')
  validate(json.dumps(record['approval']).encode(),r,initial,up,c,datetime.datetime.now(datetime.timezone.utc))
  require(r['github']==ctx,'offline context mismatch');dest.write_bytes(approval_record.read_bytes());return record
 return run.execute(ready,upload,output,environ=env,client=Offline(),wait_fn=offline_wait,quiet_fn=quiet_container)
if __name__=='__main__':
 p=argparse.ArgumentParser()
 for n in ['protocol','ready','upload','approval-record','context','attestation','output']:p.add_argument('--'+n,type=pathlib.Path,required=True)
 a=p.parse_args();execute(a.protocol,a.ready,a.upload,a.approval_record,a.context,a.attestation,a.output)
