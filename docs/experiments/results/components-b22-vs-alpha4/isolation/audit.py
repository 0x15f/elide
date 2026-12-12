#!/usr/bin/env python3
"""Read-only preflight; never authorizes timing. No Docker inspect/environment reads."""
import argparse,datetime,hashlib,json,pathlib,subprocess,sys

def digest(path):
 return hashlib.sha256(pathlib.Path(path).read_bytes()).hexdigest()
def command(args):
 return subprocess.check_output(args,text=True,stderr=subprocess.PIPE).strip()
def now():return datetime.datetime.now(datetime.timezone.utc)
p=argparse.ArgumentParser();p.add_argument('--registry',required=True);p.add_argument('--holds',required=True);p.add_argument('--output',required=True);a=p.parse_args()
start=now();registry=json.loads(pathlib.Path(a.registry).read_text());holds=json.loads(pathlib.Path(a.holds).read_text());errors=[];owned=[]
# Inventory only ID and Compose ownership label; do not collect names/images/commands/env.
context=command(['docker','context','show'])
if not registry.get('expected_context') or context!=registry['expected_context']:errors.append('Docker context binding missing or mismatched')
all_rows=command(['docker','ps','-a','--no-trunc','--format','{{.ID}}\t{{.Label "com.docker.compose.project"}}\t{{.Names}}']).splitlines()
running=set(command(['docker','ps','-q','--no-trunc']).splitlines())
projects=set(registry['owned_projects']);prefixes=tuple(registry['recognized_owned_prefixes']);seen={}
for line in all_rows:
 parts=line.split('\t');identity=parts[0];project=parts[1] if len(parts)>1 else '';name=parts[2] if len(parts)>2 else '';seen[identity]={'project':project,'name':name}
 expected=registry['expected_containers'].get(identity)
 name_owned=bool(name and name.startswith(tuple(registry.get('recognized_owned_name_prefixes',['elide-']))))
 if project in projects or (project and project.startswith(prefixes)) or name_owned or expected is not None:
  row={'container_id':identity,'compose_project':project,'running':identity in running};owned.append(row)
  if project and project not in projects:errors.append('Unregistered apparent owned project: '+project)
  if not project and name_owned and expected is None:errors.append('Unregistered apparent owned unlabeled container: '+identity)
  if identity in running:errors.append('Owned container running: '+identity)
for identity,expected in registry['expected_containers'].items():
 if identity not in seen:errors.append('Expected owned container missing; reconcile registry: '+identity)
 else:
  match=(seen[identity]['project']==expected) if isinstance(expected,str) else (seen[identity]['project']==expected.get('compose_project','') and seen[identity]['name']==expected.get('name') and bool(expected.get('owner')))
  if not match:errors.append('Expected owned container ownership mismatch: '+identity)
if registry.get('registry_review_complete') is not True:errors.append('Root ownership registry review incomplete')
if not registry.get('source_pins'):errors.append('Exact source pins missing')
for name,pin in registry.get('source_pins',{}).items():
 try:
  if digest(pin['path'])!=pin['sha256']:errors.append('Source pin mismatch: '+name)
 except OSError:errors.append('Source pin unreadable: '+name)
required=set(registry.get('required_hold_agents',[]));acks={x['agent']:x for x in holds.get('agent_acknowledgments',[])}
if not required:errors.append('Explicit active-agent inventory missing')
for agent in required:
 row=acks.get(agent,{})
 if row.get('held') is not True:errors.append('Missing held acknowledgment: '+agent)
if holds.get('local_workload_inventory_reviewed') is not True:errors.append('Root local-process inventory review missing')
if holds.get('no_other_owned_workloads') is not True:errors.append('Root local workload hold missing')
try:
 t=datetime.datetime.fromisoformat(holds['observed_at_utc']);age=(start-t).total_seconds()
 if age<0 or age>60:errors.append('Hold evidence not within previous 60 seconds')
except (KeyError,ValueError,TypeError):errors.append('Invalid hold timestamp')
# Second sweep rejects running-container changes during inventory, still non-atomic.
running2=set(command(['docker','ps','-q','--no-trunc']).splitlines())
if running!=running2:errors.append('Docker running inventory changed during audit')
result={'schema':1,'kind':'quiet_slot_preflight_only','started_at_utc':start.isoformat(),'ended_at_utc':now().isoformat(),'docker_context':context,'registry_sha256':digest(a.registry),'holds_sha256':digest(a.holds),'owned_containers':owned,'errors':errors,'pass':not errors,'timing_authorized':False,'limitations':['Registry completeness requires explicit root review; unlabeled or differently named owned resources cannot be inferred.','Single Docker context only; root must enumerate every used daemon/context/remote host.','Read-only snapshots are non-atomic; freeze starts before audit and hold through both complete stages.','Agent/local hold declarations are evidence of acknowledgment, not OS scheduling enforcement.','No unrelated container metadata retained; no CPU-interference magnitude established.']}
pathlib.Path(a.output).write_text(json.dumps(result,indent=2)+'\n');print(json.dumps({'pass':not errors,'timing_authorized':False,'error_count':len(errors)}));sys.exit(0 if not errors else 1)
