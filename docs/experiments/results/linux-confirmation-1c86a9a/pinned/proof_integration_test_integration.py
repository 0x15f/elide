import unittest,tempfile,pathlib,json,hashlib,sys,types
from unittest.mock import patch
import readiness,image_inventory,evidence_plan,container_execute
from launcher import Abort
class Tests(unittest.TestCase):
 def setUp(self):
  self.t=tempfile.TemporaryDirectory();self.addCleanup(self.t.cleanup);self.root=pathlib.Path(self.t.name).resolve()
 def put(self,n,b='x'):
  p=self.root/n;p.parent.mkdir(parents=True,exist_ok=True);p.write_text(b);return p
 def test_confirm_mode_cannot_reach_docker(self):
  p=self.put('config',json.dumps({'mode':'invalid-mode'}));calls=[]
  with self.assertRaises(Abort):readiness.run(p,lambda a:calls.append(a))
  self.assertEqual(calls,[])
 def test_secret_environment_before_runner_import(self):
  with patch.dict('os.environ',{'GH_TOKEN':'fake-not-real'}):
   with self.assertRaisesRegex(RuntimeError,'credential'):container_execute.execute(None,None,None,None,None,None,None)
 def test_network_interface_rejects_eth(self):
  with patch.object(pathlib.Path,'iterdir',return_value=[pathlib.Path('lo'),pathlib.Path('eth0')]):
   with self.assertRaisesRegex(RuntimeError,'loopback'):container_execute.network_snapshot()
 def test_image_inventory_no_start(self):
  d=self.put('Dockerfile','FROM php@'+image_inventory.BASE);log=self.put('build.log');packages=self.put('packages');calls=[];ident='sha256:'+'a'*64
  def invoke(a):
   calls.append(a);return json.dumps([{'Id':ident,'Os':'linux','Architecture':'amd64'}]).encode()
  out=self.root/'inventory';result=image_inventory.capture(ident,d,log,packages,out,invoke)
  self.assertEqual(calls,[['image','inspect',ident]]);self.assertEqual(result['packages_sha256'],image_inventory.sha(packages))
 def test_wrong_image_abort(self):
  d=self.put('Dockerfile',image_inventory.BASE)
  with self.assertRaises(ValueError):image_inventory.capture('sha256:'+'a'*64,d,d,d,self.root/'out',lambda a:b'[{"Id":"wrong","Os":"linux","Architecture":"amd64"}]')
 def test_exact_inventory_export_hidden(self):
  f=self.put('preparation/fixture/.elide-stock/x');r=self.put('ready.json',json.dumps({'pinned_files':{},'inventory_roots':{'reference':{'path':str(f.parent.parent),'files':{'.elide-stock/x':hashlib.sha256(b'x').hexdigest()}}}}))
  self.put('checkout/.git/config');self.put('preparation/auth.json')
  plan=evidence_plan.make(self.root,r);out=self.root.parent/(self.root.name+'-export');self.addCleanup(lambda:__import__('shutil').rmtree(out,ignore_errors=True));evidence_plan.copy(plan,out)
  self.assertTrue((out/'public-metadata/inventories/reference/.elide-stock/x').is_file());self.assertFalse(any('.git/' in n or 'auth.json' in n for n in plan))
 def test_changed_inventory_file_abort(self):
  f=self.put('frozen/x');r=self.put('ready.json',json.dumps({'pinned_files':{},'inventory_roots':{'x':{'path':str(f.parent),'files':{'x':'0'*64}}}}))
  with self.assertRaises(ValueError):evidence_plan.make(self.root,r)
 def test_auth_in_inventory_abort(self):
  f=self.put('frozen/auth.json');r=self.put('ready.json',json.dumps({'pinned_files':{},'inventory_roots':{'x':{'path':str(f.parent),'files':{'auth.json':hashlib.sha256(b'x').hexdigest()}}}}))
  with self.assertRaises(ValueError):evidence_plan.make(self.root,r)
if __name__=='__main__':unittest.main()

class ReadinessFlow(unittest.TestCase):
 def test_fake_readiness_cleanup_and_no_confirmation(self):
  from unittest.mock import patch
  import tempfile
  with tempfile.TemporaryDirectory() as td:
   base=pathlib.Path(td).resolve();w=base/'work';w.mkdir();events=[]
   for n in ['protocol','adapter','checkout','originals','integration']:(w/n).mkdir()
   (w/'composer').write_bytes(b'phar');(w/'integration/Dockerfile.prototype').write_text('FROM pinned');(w/'image-build.log').write_text('build')
   image={'Id':'sha256:'+'a'*64,'Os':'linux','Architecture':'amd64'};packages='php\t8.5.13\tamd64\n'
   inv={'image_id':image['Id'],'dockerfile_sha256':readiness.digest(w/'integration/Dockerfile.prototype'),'base_child_digest':image_inventory.BASE,'build_log_sha256':readiness.digest(w/'image-build.log'),'image_inspection':image,'image_config_sha256':hashlib.sha256(json.dumps(image,sort_keys=True,separators=(',',':')).encode()).hexdigest(),'packages_sha256':None};(w/'image-inventory.json').write_text(json.dumps(inv))
   c={n:str(w/n) for n in ['protocol','adapter','checkout','originals','integration','composer']};c.update(mode='readiness',work=str(w),image_id=image['Id'],composer_sha256=readiness.digest(w/'composer'),dockerfile_sha256=inv['dockerfile_sha256'],metadata={'GITHUB_RUN_ID':'123'},preregistration='c'*40,plan_path='plan',workflow_path='workflow',experiment='future-candidate',candidate='d'*40,export=str(base/'export'))
   config=w/'config.json';config.write_text(json.dumps(c))
   class Fake:
    def __init__(self,*a):self.cid='b'*64;self.image=image['Id'];self.name='elide-confirmation-123-1'
    def call(self,args):events.append(args);return json.dumps([image])
    def create(self):events.append(['create'])
    def exec(self,args,metadata=None):
     events.append(args)
     if args[0]=='cat':return packages
     if 'freeze.py' in args[1]:(w/'ready.json').write_text(json.dumps({'pinned_files':{},'inventory_roots':{}}))
     return ''
    def cleanup(self):events.append(['cleanup'])
   with patch.object(readiness,'Runtime',Fake):result=readiness.run(config)
   self.assertEqual(result['status'],'PREPARED-NOT-MEASURED');self.assertIn(['cleanup'],events)
   self.assertEqual(json.loads((w/'image-inventory.json').read_text())['packages_sha256'],hashlib.sha256(packages.encode()).hexdigest())
   self.assertFalse(any('container_execute.py' in ' '.join(e) or 'host_approve.py' in ' '.join(e) for e in events));self.assertFalse((w/'runtime-session.json').exists());self.assertTrue((base/'export/export-manifest.json').is_file())

class PublicCacheEvidence(unittest.TestCase):
 def test_real_shaped_cache_source_and_reference_inventory(self):
  with tempfile.TemporaryDirectory() as td:
   root=pathlib.Path(td).resolve();frozen=root/'preparation/frozen';fixture=root/'preparation/fixtures/reference'
   paths={frozen:['vendor/laravel/framework/src/Illuminate/Cache/Repository.php'],fixture:['bootstrap/cache/packages.php','bootstrap/cache/services.php']};rows={}
   for i,(folder,names) in enumerate(paths.items()):
    files={}
    for n in names:
     f=folder/n;f.parent.mkdir(parents=True,exist_ok=True);f.write_text('public');files[n]=hashlib.sha256(b'public').hexdigest()
    rows[str(i)]={'path':str(folder),'files':files}
   ready=root/'ready.json';ready.write_text(json.dumps({'pinned_files':{},'inventory_roots':rows}))
   plan=evidence_plan.make(root,ready);out=root.parent/(root.name+'-export')
   try:
    evidence_plan.copy(plan,out);self.assertEqual(len(plan),4)
   finally:__import__('shutil').rmtree(out,ignore_errors=True)

class ExportBoundary(unittest.TestCase):
 def test_inside_work_rejected_before_docker(self):
  with tempfile.TemporaryDirectory() as td:
   work=pathlib.Path(td).resolve();config=work/'config';config.write_text(json.dumps({'mode':'readiness','work':str(work),'export':str(work/'nested-export')}));calls=[]
   with self.assertRaisesRegex(Abort,'outside work'):readiness.run(config,lambda a:calls.append(a))
   self.assertEqual(calls,[])
