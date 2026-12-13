"""Safe explicit evidence copier. No filesystem or network work on import."""
from pathlib import Path,PurePosixPath
import hashlib,json,shutil
class Unsafe(ValueError):pass
BAD={'.git','auth.json','composer-auth.json','cache','.cache','caches','home'}
def export(root,destination,relative_files):
 root=Path(root).resolve();destination=Path(destination)
 if destination.exists():raise Unsafe('fresh destination required')
 if destination.resolve()==root or root in destination.resolve().parents:raise Unsafe('export must be outside source tree')
 approved=[]
 for name in relative_files:
  rel=PurePosixPath(name)
  if not isinstance(name,str) or rel.is_absolute() or not rel.parts or any(x in {'..','.'} or x.lower() in BAD for x in rel.parts):raise Unsafe('forbidden export path')
  if str(rel)!=name:raise Unsafe('noncanonical path')
  # Every path component is inspected before resolve; no symlink traversal.
  p=root
  for part in rel.parts:
   p=p/part
   if p.is_symlink():raise Unsafe('symlink forbidden')
  if not p.is_file() or root not in p.resolve().parents:raise Unsafe('not a contained regular file')
  # Explicit top-level whitelist; generated artifact hidden tree permitted.
  parts=rel.parts
  allowed=(parts[0] in {'proof','result','logs','public-metadata'} or
   (parts[0]=='fixtures' and len(parts)>=4 and (parts[2]=='.elide-stock' or parts[2:] == ('app','Workload.php'))))
  if not allowed:raise Unsafe('unapproved evidence category')
  approved.append((name,p,hashlib.sha256(p.read_bytes()).hexdigest()))
 if len(set(x[0] for x in approved))!=len(approved):raise Unsafe('duplicate export entry')
 destination.mkdir(parents=True,exist_ok=False)
 manifest={}
 for name,p,expected in approved:
  target=destination/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,target)
  actual=hashlib.sha256(target.read_bytes()).hexdigest()
  if actual!=expected:raise Unsafe('source changed during export')
  manifest[name]=actual
 (destination/'export-manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
 return manifest
