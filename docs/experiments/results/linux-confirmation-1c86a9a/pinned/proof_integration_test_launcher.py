import copy,importlib.util,pathlib,tempfile,unittest,json
spec=importlib.util.spec_from_file_location('launcher',pathlib.Path(__file__).with_name('launcher.py'));m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
class Tests(unittest.TestCase):
 def setUp(self):
  self.t=tempfile.TemporaryDirectory();self.addCleanup(self.t.cleanup);self.calls=[]
  self.r=m.Runtime(self.t.name,'sha256:'+'a'*64,123,1,self.fake);self.cid='b'*64
  self.row={'Id':self.cid,'Image':self.r.image,'Config':{'User':self.r.user,'Labels':{'org.elide.owner':m.OWNER,'org.elide.run':self.r.name}},'HostConfig':{'ReadonlyRootfs':True,'CapDrop':['ALL'],'SecurityOpt':['no-new-privileges'],'Privileged':False,'PortBindings':{},'PublishAllPorts':False,'Binds':[self.t.name+':'+self.t.name+':rw']},'NetworkSettings':{'Networks':{'bridge':{}}},'State':{'Running':True}}
 def fake(self,a):
  self.calls.append(a)
  if a[0]=='ps':return 0,(self.cid+'\n') if self.r.cid else '', ''
  if a[0]=='create':return 0,self.cid+'\n',''
  if a[0]=='inspect':return 0,json.dumps([self.row]),''
  if a[:2]==['network','disconnect']:self.row['NetworkSettings']['Networks']={}
  return 0,'',''
 def test_ready_default_has_no_timing_api(self):
  self.r.create();self.r.exec(['python3','prepare-linux.py','--help']);self.r.cleanup()
  self.assertFalse(any('GH_TOKEN' in ' '.join(x) or 'run.py' in x for x in self.calls))
 def test_isolation_pass(self):
  self.r.create();self.r.disconnect();self.assertEqual(self.r.assert_isolated()['networks'],{})
 def test_network_remains_abort(self):
  self.r.create();self.r.detached=True
  with self.assertRaises(m.Abort):self.r.assert_isolated()
 def test_changed_image_no_delete(self):
  self.r.create();self.row['Image']='sha256:'+'c'*64
  with self.assertRaises(m.Abort):self.r.cleanup()
  self.assertFalse(any(x[0]=='rm' for x in self.calls))
 def test_wrong_label_abort(self):
  self.r.create();self.row['Config']['Labels']['org.elide.owner']='other'
  with self.assertRaises(m.Abort):self.r.inspect()
 def test_wrong_run_abort(self):
  self.r.create();self.row['Config']['Labels']['org.elide.run']='other'
  with self.assertRaises(m.Abort):self.r.inspect()
 def test_mount_changed_abort(self):
  self.r.create();self.row['HostConfig']['Binds'].append('/secret:/secret:ro')
  with self.assertRaises(m.Abort):self.r.inspect()
 def test_subprocess_failure_retained(self):
  self.r.invoke=lambda a:(7,'partial','error')
  with self.assertRaises(m.Abort):self.r.call(['ps'])
  self.assertEqual(json.loads((pathlib.Path(self.t.name)/'oci-journal.json').read_text())[0]['exit'],7)
 def test_wrong_attempt_refused(self):
  with self.assertRaises(m.Abort):m.Runtime(self.t.name,self.r.image,123,2,self.fake)
 def test_no_launcher_token_env(self):
  self.r.create();self.r.exec(['php','probe.php']);cmd=self.calls[-1]
  self.assertIn('env',cmd);self.assertIn('-i',cmd);self.assertFalse(any('TOKEN' in s for s in cmd))
if __name__=='__main__':unittest.main()

class TimeoutTests(unittest.TestCase):
 def test_timeout_stdout_stderr_retained(self):
  from unittest.mock import patch
  import subprocess
  with tempfile.TemporaryDirectory() as td:
   runtime=m.Runtime(td,'sha256:'+'a'*64,123,1)
   with patch.object(subprocess,'run',side_effect=subprocess.TimeoutExpired(['docker'],1,output=b'partial',stderr=b'failed')):
    with self.assertRaises(m.Abort):runtime.call(['exec','owned','fake'])
   journal=json.loads((pathlib.Path(td)/'oci-journal.json').read_text())
   self.assertEqual(journal[0]['exit'],124);self.assertEqual(journal[0]['stdout'],'partial');self.assertIn('failed',journal[0]['stderr'])
