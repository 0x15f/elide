import unittest,tempfile,pathlib
from export_evidence import export,Unsafe
class Tests(unittest.TestCase):
 def setUp(self):
  self.t=tempfile.TemporaryDirectory();self.addCleanup(self.t.cleanup);self.base=pathlib.Path(self.t.name);self.root=self.base/'work';self.root.mkdir()
 def put(self,n):
  p=self.root/n;p.parent.mkdir(parents=True,exist_ok=True);p.write_text('public');return p
 def test_hidden_actual_artifact_included(self):
  n='fixtures/elide-application-benchmark-123456abcdef/.elide-stock/manifest.json';self.put(n)
  self.assertIn(n,export(self.root,self.base/'out',[n]))
 def test_secrets_and_git_excluded(self):
  for i,n in enumerate(['proof/.git/config','proof/auth.json','proof/home/x','checkout/.git/config','proof/cache/file','proof/composer-auth.json']):
   self.put(n)
   with self.assertRaises(Unsafe):export(self.root,self.base/('out'+str(i)),[n])
 def test_symlink_excluded(self):
  self.put('proof/x');(self.root/'proof/y').symlink_to(self.root/'proof/x')
  with self.assertRaises(Unsafe):export(self.root,self.base/'out',['proof/y'])
 def test_traversal_excluded(self):
  with self.assertRaises(Unsafe):export(self.root,self.base/'out',['proof/../x'])
 def test_vendor_excluded(self):
  self.put('vendor/a')
  with self.assertRaises(Unsafe):export(self.root,self.base/'out',['vendor/a'])
if __name__=='__main__':unittest.main()
