"""PRIVATE source-only OCI lifecycle prototype; never builds/pulls or polls APIs.
The root must separately authorize actual execution. CLI deliberately absent.
"""
import hashlib,json,pathlib,re,subprocess,os
OWNER='root-benchmark-environment-design'
class Abort(RuntimeError):pass

def need(ok,msg):
 if not ok:raise Abort(msg)

class Runtime:
 def __init__(self,work,image_id,run_id,attempt,invoke=None):
  self.work=pathlib.Path(work);self.image=image_id;self.cid=None;self.detached=False
  self.invoke=invoke or self._invoke
  need(self.work.is_absolute() and not self.work.is_symlink(),'absolute owned work path required')
  need(re.fullmatch(r'sha256:[a-f0-9]{64}',image_id) is not None,'actual derived image ID required')
  need(re.fullmatch(r'[1-9][0-9]*',str(run_id)) is not None and attempt==1,'unique first attempt required')
  self.name='elide-confirmation-'+str(run_id)+'-1';self.journal=[];self.user=str(os.getuid())+':'+str(os.getgid())
 def _invoke(self,args):
  try:
   p=subprocess.run(['docker',*args],capture_output=True,text=True,timeout=4000 if args and args[0]=='exec' else 120)
   return p.returncode,p.stdout,p.stderr
  except subprocess.TimeoutExpired as e:
   def decode(v):return v.decode('utf-8','replace') if isinstance(v,bytes) else (v or '')
   return 124,decode(e.stdout),decode(e.stderr)+'\nDOCKER_CLIENT_TIMEOUT_RETAINED\n'
 def call(self,args):
  code,out,err=self.invoke(args);self.journal.append({'argv':['docker',*args],'exit':code,'stdout':out,'stderr':err})
  self.work.mkdir(parents=True,exist_ok=True)
  (self.work/'oci-journal.json').write_text(json.dumps(self.journal,indent=2)+'\n')
  need(code==0,'Docker operation failed; evidence retained')
  return out
 def inspect(self):
  need(self.cid is not None,'owned CID missing')
  rows=json.loads(self.call(['inspect',self.cid]));need(len(rows)==1,'ambiguous inspect')
  r=rows[0]
  need(r['Id']==self.cid and r['Image']==self.image,'CID/image identity changed')
  need(r['Config']['Labels'].get('org.elide.owner')==OWNER,'owner mismatch')
  need(r['Config']['Labels'].get('org.elide.run')==self.name,'run mismatch')
  need(r['Config'].get('User')==self.user,'runtime UID/GID changed')
  h=r['HostConfig'];need(h['ReadonlyRootfs'] and not h.get('Privileged'),'rootfs isolation changed')
  need(h.get('CapDrop')==['ALL'] and 'no-new-privileges' in h.get('SecurityOpt',[]),'capability isolation changed')
  need(not h.get('PortBindings') and not h.get('PublishAllPorts'),'published port forbidden')
  binds=h.get('Binds') or [];need(binds==[str(self.work)+':'+str(self.work)+':rw'],'mount identity changed')
  return r
 def create(self):
  need(self.cid is None,'container creation cannot retry')
  # Refuse other running containers on this fresh VM; later checks permit ONLY self.
  need(not self.call(['ps','-q','--no-trunc']).strip(),'other running container')
  args=['create','--name',self.name,'--label','org.elide.owner='+OWNER,'--label','org.elide.run='+self.name,
   '--platform','linux/amd64','--user',self.user,'--read-only','--network','bridge','--cap-drop','ALL',
   '--security-opt','no-new-privileges','--pids-limit','256','--tmpfs','/tmp:rw,nosuid,size=256m',
   '--volume',str(self.work)+':'+str(self.work)+':rw',
   '--workdir',str(self.work),'--entrypoint','python3',self.image,'-c','import time; time.sleep(14400)']
  raw=self.call(args).strip();need(re.fullmatch('[a-f0-9]{64}',raw) is not None,'invalid created CID');self.cid=raw
  self.call(['start',self.cid]);self.inspect()
 def exec(self,argv,metadata=None):
  need(self.cid is not None,'no runtime');need(all(isinstance(a,str) for a in argv),'argv invalid')
  # No host environment forwarding, Docker socket, ports, or GitHub credentials.
  metadata={} if metadata is None else metadata
  allowed={'GITHUB_ACTIONS','GITHUB_REPOSITORY','GITHUB_RUN_ATTEMPT','GITHUB_RUN_ID','GITHUB_WORKFLOW_SHA','GITHUB_WORKFLOW_REF','ImageOS','ImageVersion'}
  need(set(metadata)<=allowed and all(isinstance(v,str) for v in metadata.values()),'unexpected environment metadata')
  return self.call(['exec','--workdir',str(self.work),self.cid,'env','-i','PATH=/usr/local/bin:/usr/bin:/bin',
   'HOME='+str(self.work/'home'),'TMPDIR='+str(self.work/'tmp'),'LANG=C.UTF-8','LC_ALL=C.UTF-8','TZ=UTC',*[k+'='+v for k,v in sorted(metadata.items())],*argv])
 def disconnect(self):
  r=self.inspect();nets=r['NetworkSettings']['Networks'];need(set(nets)=={'bridge'},'unexpected network before isolation')
  self.call(['network','disconnect','bridge',self.cid]);self.detached=True
  self.assert_isolated()
 def host_owned_processes(self):
  allowed={os.getpid()};pid=os.getpid()
  while pid>1:
   try:
    line=pathlib.Path('/proc/'+str(pid)+'/stat').read_text();pid=int(line[line.rfind(')')+2:].split()[1]);allowed.add(pid)
   except (OSError,ValueError,IndexError):break
  matches=[]
  for p in pathlib.Path('/proc').iterdir():
   if not p.name.isdigit() or int(p.name) in allowed:continue
   try:
    cmd=(p/'cmdline').read_bytes().replace(b'\0',b' ').decode('utf-8','replace')
    if str(self.work) in cmd:matches.append(int(p.name))
   except OSError:pass
  need(not matches,'other host owned-path process active')
  return matches
 def assert_isolated(self):
  r=self.inspect();need(self.detached and r['State']['Running'],'runtime missing/stopped')
  need(r['NetworkSettings']['Networks']=={},'network remains attached')
  running=self.call(['ps','-q','--no-trunc']).splitlines();need(running==[self.cid],'other runtime active')
  return {'cid':self.cid,'image_id':self.image,'networks':{},'running_containers':running}
 def cleanup(self):
  if self.cid is None:return
  # Never guess names or rm broad resources. Failed identity gate leaves container
  # untouched and exposes retained failure for manual root review.
  self.inspect();self.call(['stop','--time','5',self.cid]);self.call(['rm',self.cid])
