"""Source-only configuration tests; no runtime, SDK, API, or workload executes."""
import json,os,pathlib,tempfile,unittest
from unittest.mock import patch
from configure import configure
CANDIDATE='4fb6ba95e49addd28e7bf213641c9a05ab390b3b'
class ConfigureTests(unittest.TestCase):
 def setUp(self):
  self.t=tempfile.TemporaryDirectory();self.addCleanup(self.t.cleanup);self.root=pathlib.Path(self.t.name).resolve();self.checkout=self.root/'checkout';self.checkout.mkdir();base=self.checkout/'tools/confirmation'
  (base/'oci').mkdir(parents=True);(base/'oci/Dockerfile.prototype').write_text('FROM pinned')
  (base/'prepare-adapter').mkdir();(base/'prepare-adapter/prepare-linux.py').write_text("CANDIDATE='"+CANDIDATE+"'\n")
  (base/'plans').mkdir();self.plan=base/'plans/linux-formal-v2.json';self.plan.write_text(json.dumps({'status':'PREREGISTERED','candidate_commit':CANDIDATE,'experiment_id':'linux-x64-4fb6ba9-confirm-v2'}))
  self.env={k:'test' for k in ['GITHUB_ACTIONS','GITHUB_REPOSITORY','GITHUB_RUN_ID','GITHUB_WORKFLOW_SHA','GITHUB_WORKFLOW_REF','ImageOS','ImageVersion']};self.env['GITHUB_RUN_ATTEMPT']='1'
 def call(self,mode='readiness',candidate=CANDIDATE):
  with patch.dict(os.environ,self.env):return configure(self.checkout,self.root/'work','a'*40,candidate,'linux-x64-4fb6ba9-confirm-v2','sha256:'+'b'*64,self.root/'export',mode)
 def test_readiness_default_keeps_static_plan(self):
  c=self.call();self.assertEqual(c['mode'],'readiness');self.assertEqual(c['plan_path'],'tools/confirmation/plans/linux-readiness-v1.json')
 def test_prepare_confirm_has_exact_plan_and_no_transition(self):
  c=self.call('prepare-confirm');self.assertEqual(c['mode'],'prepare-confirm');self.assertEqual(c['plan_path'],'tools/confirmation/plans/linux-formal-v2.json')
 def test_pending_plan_rejected_before_copy(self):
  d=json.loads(self.plan.read_text());d['candidate_commit']=None;self.plan.write_text(json.dumps(d))
  with self.assertRaises(ValueError):self.call('prepare-confirm')
  self.assertFalse((self.root/'work').exists())
 def test_unreviewed_candidate_rejected(self):
  d=json.loads(self.plan.read_text());d['candidate_commit']='c'*40;self.plan.write_text(json.dumps(d))
  with self.assertRaisesRegex(ValueError,'exact reviewed adapter'):self.call('prepare-confirm','c'*40)
 def test_direct_confirm_mode_rejected(self):
  with self.assertRaises(ValueError):self.call('confirm')
if __name__=='__main__':unittest.main()
