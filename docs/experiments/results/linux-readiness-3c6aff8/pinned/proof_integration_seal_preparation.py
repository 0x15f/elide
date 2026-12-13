"""Add integration/runtime inputs to adapter proof before freeze; no workload."""
import argparse,json,pathlib,hashlib
p=argparse.ArgumentParser();p.add_argument('--preparation',type=pathlib.Path,required=True);p.add_argument('--integration',type=pathlib.Path,required=True);p.add_argument('--inventory',type=pathlib.Path,required=True)
def seal(preparation,integration,inventory):
 data=json.loads(preparation.read_text())
 if data.get('status')!='UNTIMED-PREPARATION-PASS':raise ValueError('preparation did not pass')
 for f in integration.iterdir():
  if f.is_file() and f.suffix in {'.py','.md','.prototype'}:data['proof_files']['integration:'+f.name]=str(f.resolve())
 data['proof_files']['oci-image-inventory']=str(inventory.resolve())
 inv=json.loads(inventory.read_text())
 for name,key in [('image-build.log','build_log_sha256'),('image-packages.tsv','packages_sha256')]:
  f=inventory.parent/name
  if hashlib.sha256(f.read_bytes()).hexdigest()!=inv[key]:raise ValueError('runtime inventory proof changed')
  data['proof_files']['oci:'+name]=str(f.resolve())
 preparation.write_text(json.dumps(data,indent=2)+'\n')
if __name__=='__main__':
 a=p.parse_args();seal(a.preparation,a.integration,a.inventory)
