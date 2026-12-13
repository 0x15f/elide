"""Produce exact hash-bound evidence copy plan from frozen inventories.
No recursive directory upload. Runtime libraries remain represented by image ID
and verified hashes; no claim those bytes are in downloaded proof archives.
"""
import json,pathlib,hashlib
from export_evidence import Unsafe,BAD
# Hash-bound public framework Cache classes and bootstrap/cache are evidence,
# not operational dependency caches. Global/home caches never enter inventories.
SENSITIVE={'.git','auth.json','composer-auth.json','composer-cache','composer-home','.cache'}

def make(work,ready_path):
 work=pathlib.Path(work).resolve();ready=json.loads(pathlib.Path(ready_path).read_text());entries={}
 def add(path,destination,expected=None):
  p=pathlib.Path(path)
  if not p.is_absolute() or p.is_symlink() or not p.resolve().is_relative_to(work):raise Unsafe('evidence source outside owned work')
  relative=p.relative_to(work).parts
  if relative[0].lower() in {'home','cache','caches','composer-home','composer-cache'}:raise Unsafe('operational work root')
  for part in relative:
   if part.lower() in SENSITIVE or part.startswith('.env'):raise Unsafe('secret/cache/git evidence path')
  h=hashlib.sha256(p.read_bytes()).hexdigest()
  if expected is not None and h!=expected:raise Unsafe('frozen evidence hash changed')
  if destination in entries:raise Unsafe('duplicate destination')
  entries[destination]={'source':str(p),'sha256':h}
 add(ready_path,'proof/ready.json')
 for name,row in ready['pinned_files'].items():
  p=pathlib.Path(row['path'])
  if p.is_relative_to(work):add(p,'public-metadata/pins/'+hashlib.sha256(name.encode()).hexdigest()+'/'+p.name,row['sha256'])
 # Reference artifacts/source/dependency fixture inventories are exact frozen
 # manifests, not an instruction to recursively upload arbitrary new files.
 for name,row in ready['inventory_roots'].items():
  root=pathlib.Path(row['path'])
  for rel,expected in row['files'].items():
   if pathlib.PurePosixPath(rel).is_absolute() or '..' in pathlib.PurePosixPath(rel).parts:raise Unsafe('inventory traversal')
   add(root/rel,'public-metadata/inventories/'+name+'/'+rel,expected)
 for name in ['oci-journal.json','readiness-status.json','image-inventory.json','image-build.log']:
  p=work/name
  if p.exists():add(p,'logs/'+name)
 return entries

def copy(plan,destination):
 import shutil
 d=pathlib.Path(destination)
 if d.exists():raise Unsafe('fresh export destination required')
 # Validate the ENTIRE explicit plan first; include hidden only where listed.
 for rel,row in plan.items():
  parts=pathlib.PurePosixPath(rel).parts
  if not parts or pathlib.PurePosixPath(rel).is_absolute() or '..' in parts or any(x.lower() in SENSITIVE or x.startswith('.env') for x in parts):raise Unsafe('forbidden destination')
  if parts[0] not in {'proof','result','logs','public-metadata','fixtures'}:raise Unsafe('category not allowed')
  p=pathlib.Path(row['source'])
  if p.is_symlink() or not p.is_file() or hashlib.sha256(p.read_bytes()).hexdigest()!=row['sha256']:raise Unsafe('source changed')
  if any(x.is_symlink() for x in p.parents):raise Unsafe('symlink ancestor')
 d.mkdir(parents=True,exist_ok=False)
 for rel,row in plan.items():
  t=d/rel;t.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(row['source'],t)
  if hashlib.sha256(t.read_bytes()).hexdigest()!=row['sha256']:raise Unsafe('copy changed')
 (d/'export-manifest.json').write_text(json.dumps(plan,indent=2)+'\n')

def failed_plan(work):
 """Recover explicit journals and adapter proof/log files, never fixture homes."""
 root=pathlib.Path(work).resolve();entries={}
 for name in ['oci-journal.json','readiness-status.json','confirmation-host-status.json','image-inventory.json','image-build.log']:
  p=root/name
  if p.is_file() and not p.is_symlink():entries['logs/'+name]={'source':str(p),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
 # Scope is adapter's designated proof directory, not arbitrary recursive work.
 proof=root/'preparation/proof'
 if proof.is_dir() and not proof.is_symlink():
  for p in sorted(proof.iterdir()):
   if p.is_file() and not p.is_symlink() and p.suffix in {'.json','.stdout','.stderr','.log','.lock','.yml'} and p.name.lower() not in BAD and not p.name.startswith('.env'):
    entries['proof/partial/'+p.name]={'source':str(p),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
 return entries

def add_results(plan,work):
 root=pathlib.Path(work).resolve();result=root/'result'
 def add(p,rel):
  if p.is_symlink() or not p.is_file() or not p.resolve().is_relative_to(root):raise Unsafe('result escaped work')
  if any(x.lower() in SENSITIVE or x.startswith('.env') for x in p.relative_to(root).parts):raise Unsafe('forbidden result source')
  plan[rel]={'source':str(p),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
 if result.is_dir():
  for p in sorted(result.iterdir()):
   if p.is_file() and p.suffix in {'.json','.stderr'}:add(p,'result/'+p.name)
  # Retained ACTUAL timed artifacts are named by independently verified worker
  # witnesses; list exactly those files, not execution-fixtures/home recursively.
  for stage in ['kernel','socket']:
   manifest=result/(stage+'-actual-artifacts.json')
   if not manifest.exists():continue
   data=json.loads(manifest.read_text())
   for fixture,files in data['retained_fixture_roots'].items():
    fixture=pathlib.Path(fixture)
    if fixture.parent!=(result/'execution-fixtures').resolve():raise Unsafe('fixture parent mismatch')
    add(fixture/'app/Workload.php','fixtures/'+fixture.name+'/app/Workload.php')
    for rel,expected in files.items():
     p=fixture/'.elide-stock'/rel
     if pathlib.PurePosixPath(rel).is_absolute() or '..' in pathlib.PurePosixPath(rel).parts:raise Unsafe('artifact traversal')
     if hashlib.sha256(p.read_bytes()).hexdigest()!=expected:raise Unsafe('actual artifact changed')
     add(p,'fixtures/'+fixture.name+'/.elide-stock/'+rel)
 return plan
