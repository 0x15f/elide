import importlib.util, pathlib, tempfile, unittest, hashlib
BASE=pathlib.Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('prepare_linux',BASE/'prepare-linux.py');module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
class PrepareTests(unittest.TestCase):
 def test_observed_php_empty_native_owner_array(self):
  import json
  native=json.loads('{"frozen_elide_owners":[]}')['frozen_elide_owners']
  # Exact public SDK owner map retained from the failed untimed readiness run.
  stock={'Elide\\Runtime\\Artifact': '40665ed6df24b92ad0d16f481bea571d99f03f71ad6783b2b6f7a56e18df6c71', 'Elide\\Compiler\\Compiler': '896d0c8cd8b16e335881391132c574da547012c48c0c5e23818a465bec6ec93f', 'Elide\\Support\\Filesystem': '62d6f95f0ded99d3fa60d73037eaf94a1340c6cd3b34cb66483b399924783df4', 'Elide\\Runtime\\DefinitionPlan': '9f4f65b2741f802e7848d5f5723cf06e36c5190a118628b5422bff071c5e7932', 'Elide\\Runtime\\FrameworkOverlay': 'e0b797e5760fa8e2808f54726ff707fc4ec8243432cc33a7598cddfc60951c29', 'Elide\\Runtime\\LiveInstanceStorage': '408cc5203b61c5a8ac21db85f40384ebbbf4eef1f83e71894952d889e2e5feff', 'Elide\\Runtime\\ContainerCallbackPolicy': '7de57bf13d94ce09ca4da103172913c1df368b933ce4ba3d004dcdf03655cb4a', 'Elide\\Runtime\\CallbackRelevance': '27c8cfc4426d4c03cf731548430322b536647c2bb4c9290e9e85db6ceeb607b3', 'Elide\\Runtime\\AttributeCallbacks': 'd04b6f34654cc0e4d9a614b526d0fea04b97e701146b1c4525f53ad6e9d6deda', 'Elide\\Runtime\\GraphPolicy': 'e9e46eade7676aab419e7c6413d2801e126a18ea30ce74b728871bca3400126d', 'Elide\\Runtime\\RouteParameters': 'a1d56638681fa4975be1fa4ad4f67c11bd1c4302439e4b9ed5962e5dafe25be9', 'Elide\\Runtime\\FunctionPlan': '88f8fa262bf3beafaa67605a7e82bf4dccdc5e92eeb331f445f212221994f9e8', 'Elide\\Runtime\\BindingRecipe': '6becd86b652ba3a97c06b6bb5bd03ce780ee579709de44fb533ac229e535fc37'}
  merged,expected=module.merge_source_owners(native,stock)
  self.assertEqual(merged,stock);self.assertEqual(expected,sorted(stock))
  self.assertEqual(native,[]);self.assertEqual(len(stock),13)
 def test_source_owner_maps_preserved_and_collisions_checked(self):
  native={'Elide\\Configuration':'a'*64}
  stock={'Elide\\Configuration':'a'*64,'Elide\\Runtime\\Artifact':'b'*64}
  self.assertEqual(module.merge_source_owners(native,stock),(stock,sorted(stock)))
  with self.assertRaises(Exception):module.merge_source_owners(native,{'Elide\\Configuration':'b'*64})
  self.assertEqual(module.merge_source_owners({},stock),(stock,sorted(stock)))
 def test_malformed_source_owners_rejected(self):
  good={'Elide\\Runtime\\Artifact':'a'*64}
  malformed=[None,False,0,'', ['Elide\\Runtime\\Artifact'],[good],{'Other\\Artifact':'a'*64},{'Elide\\Generated\\App':'a'*64},{'Elide\\Runtime\\Artifact':'A'*64},{'Elide\\Runtime\\Artifact':'a'*63},{'Elide\\Runtime\\Artifact':False},{1:'a'*64}]
  for value in malformed:
   with self.subTest(value=value):
    with self.assertRaises(Exception):module.merge_source_owners(value,good)
    with self.assertRaises(Exception):module.merge_source_owners({},value)
  for empty in [[],{}]:
   with self.assertRaises(Exception):module.merge_source_owners({},empty)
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
