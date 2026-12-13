"""Fake-only source workflow validation; no Docker, SDK, API, or timers."""
import ast,json,os,pathlib,tempfile,unittest,types,sys,hashlib
from unittest.mock import patch
ROOT=pathlib.Path(__file__).resolve().parents[3]
TEXT=(ROOT/'.github/workflows/synthetic-confirmation-linux.yml').read_text()
def script(step):
 part=TEXT.split('      - name: '+step+'\n',1)[1].split('      - name:',1)[0]
 return part.split("          python3 - <<'PY'\n",1)[1].split('\n          PY',1)[0].replace('\n          ','\n')[10:]
DECISION=script('Require both preregistered lower bounds after complete HTTP audit')
BIND=script('Bind uploaded proof and explicit confirmation configuration')
CLEANUP=script('Always stop and remove only this exact owned preparation runtime')
class Tests(unittest.TestCase):
 def test_all_embedded_python_compiles(self):
  chunks=TEXT.split("python3 - <<'PY'\n")[1:]
  for chunk in chunks:
   body=chunk.split('\n          PY',1)[0];body='\n'.join(line[10:] for line in body.splitlines());ast.parse(body)
 def test_default_readiness_and_exact_pins(self):
  self.assertIn('options: [readiness, confirm]\n        default: readiness',TEXT)
  self.assertIn('actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1',TEXT)
  self.assertIn('actions/upload-artifact@cf430e030ddbb5b0abf93d22962f4752f3646cd9',TEXT)
 def test_upload_precedes_host_approval_and_decision_after_http(self):
  self.assertLess(TEXT.index('id: prepared'),TEXT.index('Wait for exact root approval'))
  self.assertLess(TEXT.index('confirm.py --config'),TEXT.index('Require both preregistered'))
  self.assertIn('if: always()',TEXT)
 def decision(self,k,s,complete=True):
  with tempfile.TemporaryDirectory() as td:
   t=pathlib.Path(td);w=t/'elide-confirmation-123-1';(w/'result').mkdir(parents=True);out=t/'elide-attempt-evidence-123-1';(out/'result').mkdir(parents=True);(out/'export-manifest.json').write_text('{}')
   (w/'result/audit.json').write_text(json.dumps({'kernel':{'one_sided_95_lower':k},'socket':{'one_sided_95_lower':s},'target_met':s>=1.6}));(w/'result/terminal.json').write_text(json.dumps({'status':'COMPLETE' if complete else 'FAILED_NO_ACCEPTANCE'}))
   error=None
   with patch.dict(os.environ,{'RUNNER_TEMP':td,'GITHUB_RUN_ID':'123'}):
    try:exec(compile(DECISION,'workflow-decision','exec'),{})
    except (SystemExit,ValueError) as e:error=e
   p=out/'result/formal-decision.json'
   return (json.loads(p.read_text()) if p.exists() else None),error
 def test_both_bounds_pass(self):self.assertTrue(self.decision(1.6,1.6)[0]['target_met'])
 def test_kernel_failure_not_hidden_by_socket_success(self):
  d,e=self.decision(1.599999,2);self.assertFalse(d['target_met']);self.assertIsInstance(e,SystemExit)
 def test_socket_failure(self):self.assertFalse(self.decision(2,1.59)[0]['target_met'])
 def test_incomplete_http_cannot_decide(self):
  d,e=self.decision(2,2,False);self.assertIsNone(d);self.assertIsInstance(e,ValueError)
 def test_malformed_uploaded_digest_aborts(self):
  with tempfile.TemporaryDirectory() as td:
   w=pathlib.Path(td)/'elide-confirmation-123-1';w.mkdir();(w/'config.json').write_text('{"mode":"prepare-confirm"}')
   with patch.dict(os.environ,{'RUNNER_TEMP':td,'GITHUB_RUN_ID':'123','PREPARED_ARTIFACT_ID':'12','PREPARED_ARTIFACT_DIGEST':'bad'}):
    with self.assertRaises(ValueError):exec(compile(BIND,'workflow-binding','exec'),{})
   self.assertFalse((w/'confirm-config.json').exists())

 def cleanup(self,use_session,probe_code=0):
  with tempfile.TemporaryDirectory() as td:
   t=pathlib.Path(td);w=t/'elide-confirmation-123-1';w.mkdir();cid='b'*64;image='sha256:'+'a'*64
   original={'argv':['docker','create','owned-only'],'exit':0,'stdout':cid+'\n','stderr':''}
   (w/'oci-journal.json').write_text(json.dumps([original]));(w/'config.json').write_text(json.dumps({'image_id':image}));prepared=t/'elide-evidence-123-1';prepared.mkdir();(prepared/'proof').write_text('IMMUTABLE PREPARED PROOF')
   if use_session:(w/'runtime-session.json').write_text(json.dumps({'cid':cid,'image_id':image}))
   calls=[]
   class FakeRuntime:
    def __init__(self,*a):self.work=w;self.journal=[]
    def cleanup(self):calls.append(self.cid);self.journal.append({'argv':['docker','rm',self.cid],'exit':0,'stdout':'removed','stderr':''});(w/'oci-journal.json').write_text(json.dumps(self.journal))
   fake=types.ModuleType('launcher');fake.Runtime=FakeRuntime
   with patch.dict(sys.modules,{'launcher':fake}),patch.dict(os.environ,{'RUNNER_TEMP':td,'GITHUB_RUN_ID':'123'}),patch('subprocess.run',return_value=types.SimpleNamespace(returncode=probe_code,stdout='',stderr='No such object' if probe_code else '')):
    exec(compile(CLEANUP,'workflow-cleanup','exec'),{})
   e=t/'elide-cleanup-evidence-123-1';status=json.loads((e/'cleanup-status.json').read_text());manifest=json.loads((e/'cleanup-manifest.json').read_text())
   for name,row in manifest['files'].items():self.assertEqual(hashlib.sha256((e/name).read_bytes()).hexdigest(),row['sha256'])
   self.assertEqual((prepared/'proof').read_text(),'IMMUTABLE PREPARED PROOF');self.assertFalse(status['prepared_proof_overwritten'])
   rows=json.loads((e/'oci-journal-final.json').read_text());self.assertEqual(rows[0],original)
   return status,rows,calls
 def test_upload_failure_before_confirm_retains_final_cleanup(self):
  status,rows,calls=self.cleanup(True);self.assertEqual(status['status'],'OWNED-RUNTIME-REMOVED');self.assertEqual(rows[-1]['argv'][1],'rm');self.assertEqual(calls,['b'*64])
 def test_interrupted_prepare_uses_journaled_exact_cid(self):
  status,rows,calls=self.cleanup(False);self.assertEqual(status['target_cid'],'b'*64);self.assertEqual(len(rows),2);self.assertEqual(calls,['b'*64])
 def test_already_removed_runtime_retains_final_evidence(self):
  status,rows,calls=self.cleanup(True,1);self.assertEqual(status['status'],'OWNED-RUNTIME-ALREADY-REMOVED');self.assertEqual(calls,[])

if __name__=='__main__':unittest.main()
