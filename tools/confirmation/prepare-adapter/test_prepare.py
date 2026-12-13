import importlib.util, pathlib, tempfile, unittest, hashlib
BASE=pathlib.Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('prepare_linux',BASE/'prepare-linux.py');module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
class PrepareTests(unittest.TestCase):
 def test_clockless_canonical_derivative(self):
  source=(BASE.parent/'originals/application.php').read_text()
  worker=source[source.index('$start = hrtime(true);'):source.index('\nSOURCE);',source.index('$start = hrtime(true);'))]
  adapted,proof=module.clockless(worker)
  self.assertEqual(proof['clock_reads_replaced'],8);self.assertNotIn('hrtime',adapted)
  self.assertIn("throw new RuntimeException('HTTP correctness or scope reset failed: '",adapted)
  self.assertIn('for ($i = 0; $i < ($smoke ? 8 : 1024); $i++) { $cycle(); }',adapted)
  self.assertNotIn('array_sum($samples)',adapted)
  self.assertEqual(adapted[:adapted.index('echo json_encode(')],worker[:worker.index('echo json_encode(')].replace('hrtime(true)','0'))
 def test_readiness_argv_matches_canonical_socket(self):
  import ast, re
  canonical=(BASE.parent/'originals/http.php').read_text()
  match=re.search(r"\$root\.'/socket.php', \$mode, ([^]]+)\]",canonical)
  self.assertIsNotNone(match)
  expected=re.findall(r"'([^']+)'",match.group(1))+['0']
  tree=ast.parse((BASE/'prepare-linux.py').read_text())
  commands=[node for node in ast.walk(tree) if isinstance(node,ast.List) and any(isinstance(item,ast.Name) and item.id=='mode' for item in node.elts) and any(isinstance(item,ast.Constant) and item.value=='0' for item in node.elts)]
  self.assertEqual(len(commands),1)
  command=commands[0].elts;index=next(i for i,item in enumerate(command) if isinstance(item,ast.Name) and item.id=='mode')
  self.assertEqual([item.value for item in command[index+1:]],expected)
 def test_clock_change_fails_closed(self):
  with self.assertRaises(Exception):module.clockless('echo json_encode([]);')
 def test_manifest_closed_dist_universe(self):
  with tempfile.TemporaryDirectory() as d:
   archive=pathlib.Path(d)/'candidate.zip';archive.write_bytes(b'fake-zip')
   dep={'name':'laravel/framework','version':'v13.46.0','dist':{'type':'zip','url':'https://example.invalid/dist','reference':'a'*40}}
   result=module.consumer_manifest({'name':'0x15f/elide','require':{'php':'^8.5'},'autoload':{'psr-4':{'Elide\\':'src/'}}},[dep],archive,'b'*40)
   self.assertEqual(result['repositories'][1],{'packagist.org':False})
   self.assertEqual(result['repositories'][0]['type'],'package')
   package=result['repositories'][0]['package'][0]
   self.assertEqual(package['dist']['type'],'zip');self.assertEqual(package['dist']['reference'],'b'*40)
   self.assertEqual(package['dist']['shasum'],hashlib.sha1(b'fake-zip').hexdigest());self.assertNotIn('source',package)
 def test_wrong_framework_rejected(self):
  with self.assertRaises(Exception):module.locked_packages({'packages':[{'name':'laravel/framework','version':'v12.0.0'}]})
 def test_missing_dist_rejected(self):
  with self.assertRaises(Exception):module.locked_packages({'packages':[{'name':'laravel/framework','version':'v13.46.0'}]})
 def test_public_lock_accepted(self):
  import json
  root=pathlib.Path(__import__('os').environ.get('ELIDE_TEST_CHECKOUT',pathlib.Path.cwd()))
  # This test fixture is full checkout public synthetic evidence, never package ZIP.
  packages=module.locked_packages(json.loads((root/module.LOCK).read_text()))
  self.assertGreater(len(packages),50)
if __name__=='__main__':unittest.main()
