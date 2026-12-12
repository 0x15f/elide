import datetime,hashlib,json,os,pathlib,subprocess,tempfile,unittest
SCRIPT=pathlib.Path(__file__).with_name('audit.py')
class AuditTests(unittest.TestCase):
 def run_case(self, mutate=None):
  with tempfile.TemporaryDirectory(prefix='elide-quiet-test-') as tmp:
   p=pathlib.Path(tmp);source=p/'source';source.write_text('pinned synthetic source')
   registry={'owned_projects':['elide-original','elide-profile'],'recognized_owned_prefixes':['elide-'],'expected_containers':{'app':'elide-original','db':'elide-original'},'registry_review_complete':True,'source_pins':{'source':{'path':str(source),'sha256':hashlib.sha256(source.read_bytes()).hexdigest()}},'required_hold_agents':['agent-a'],'expected_context':'fake-context','recognized_owned_name_prefixes':['elide-']}
   holds={'observed_at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'agent_acknowledgments':[{'agent':'agent-a','held':True}],'local_workload_inventory_reviewed':True,'no_other_owned_workloads':True}
   fake={'all':'app\telide-original\ndb\telide-original\nunrelated-sensitive-id\tprivate-company-name','running1':'','running2':''}
   if mutate:mutate(registry,holds,fake)
   (p/'registry').write_text(json.dumps(registry));(p/'holds').write_text(json.dumps(holds));(p/'fake').write_text(json.dumps(fake));(p/'count').write_text('0')
   docker=p/'docker';docker.write_text('''#!/usr/bin/env python3
import os,json,pathlib,sys
p=pathlib.Path(os.environ['FAKE_DOCKER_ROOT']);v=json.loads((p/'fake').read_text());args=sys.argv[1:]
if args==['context','show']:print('fake-context')
elif args[:2]==['ps','-a']:print(v['all'])
elif args==['ps','-q','--no-trunc']:
 n=int((p/'count').read_text())+1;(p/'count').write_text(str(n));print(v['running1' if n==1 else 'running2'])
else:raise SystemExit('UNEXPECTED COMMAND '+repr(args))
''');docker.chmod(0o755)
   env=dict(os.environ,PATH=str(p)+os.pathsep+os.environ['PATH'],FAKE_DOCKER_ROOT=str(p));out=p/'out'
   run=subprocess.run(['python3',str(SCRIPT),'--registry',str(p/'registry'),'--holds',str(p/'holds'),'--output',str(out)],env=env,capture_output=True,text=True)
   self.assertTrue(out.exists(),run.stderr);data=json.loads(out.read_text());self.assertEqual(run.returncode,0 if data['pass'] else 1);self.assertFalse(data['timing_authorized']);self.assertNotIn('unrelated-sensitive-id',out.read_text());self.assertNotIn('private-company-name',out.read_text());return data
 def rejects(self,mutate,fragment):
  d=self.run_case(mutate);self.assertFalse(d['pass']);self.assertTrue(any(fragment in x for x in d['errors']),d)
 def test_valid_fully_stopped_and_unrelated_privacy(self):self.assertTrue(self.run_case()['pass'])
 def test_original_running(self):self.rejects(lambda r,h,f:f.update(running1='app',running2='app'),'Owned container running')
 def test_unknown_owned_project(self):self.rejects(lambda r,h,f:f.update(all=f['all']+'\nnew\telide-unknown'),'Unregistered apparent owned project')
 def test_missing_expected_stopped(self):self.rejects(lambda r,h,f:f.update(all='db\telide-original'),'Expected owned container missing')
 def test_label_mismatch(self):self.rejects(lambda r,h,f:f.update(all=f['all'].replace('app\telide-original','app\telide-profile')),'ownership mismatch')
 def test_stale_hold(self):self.rejects(lambda r,h,f:h.update(observed_at_utc=(datetime.datetime.now(datetime.timezone.utc)-datetime.timedelta(seconds=120)).isoformat()),'previous 60 seconds')
 def test_future_hold(self):self.rejects(lambda r,h,f:h.update(observed_at_utc=(datetime.datetime.now(datetime.timezone.utc)+datetime.timedelta(seconds=120)).isoformat()),'previous 60 seconds')
 def test_inventory_race(self):self.rejects(lambda r,h,f:f.update(running2='new-transient-container'),'inventory changed')
 def test_source_mismatch(self):self.rejects(lambda r,h,f:r['source_pins']['source'].update(sha256='0'*64),'Source pin mismatch')
 def test_root_registry_review_required(self):self.rejects(lambda r,h,f:r.update(registry_review_complete=False),'registry review incomplete')
 def test_missing_agent_hold(self):self.rejects(lambda r,h,f:h.update(agent_acknowledgments=[]),'Missing held acknowledgment')
 def test_local_review_missing(self):self.rejects(lambda r,h,f:h.update(local_workload_inventory_reviewed=False),'local-process inventory review missing')
 def test_unlabeled_named_owned_running(self):self.rejects(lambda r,h,f:f.update(all=f['all']+'\nextra\t\telide-unlabeled',running1='extra',running2='extra'),'Owned container running')
 def test_unlabeled_expected_missing(self):self.rejects(lambda r,h,f:r['expected_containers'].update(extra={'owner':'synthetic-elide','compose_project':'','name':'elide-unlabeled'}),'Expected owned container missing')
 def test_unlabeled_expected_stopped_valid(self):
  def mutate(r,h,f):r['expected_containers']['extra']={'owner':'synthetic-elide','compose_project':'','name':'elide-unlabeled'};f['all']+='\nextra\t\telide-unlabeled'
  self.assertTrue(self.run_case(mutate)['pass'])
 def test_context_mismatch(self):self.rejects(lambda r,h,f:r.update(expected_context='another-context'),'context binding missing or mismatched')
 def test_context_binding_missing(self):self.rejects(lambda r,h,f:r.pop('expected_context'),'context binding missing or mismatched')
if __name__=='__main__':unittest.main(verbosity=2)
