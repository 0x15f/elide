"""Record a prebuilt local derived image; never builds, pulls, or starts it."""
import argparse,json,pathlib,hashlib,subprocess
BASE='sha256:feab1da432e89e2de60c795400be1f4b00d6bc76f50c79c0692c186fa3cce0b1'
def sha(p):return hashlib.sha256(pathlib.Path(p).read_bytes()).hexdigest()
def capture(image_id,dockerfile,build_log,packages,output,invoke=None):
 if output.exists():raise ValueError('inventory already exists')
 invoke=invoke or (lambda a:subprocess.check_output(['docker',*a]))
 raw=invoke(['image','inspect',image_id]);data=json.loads(raw)
 if len(data)!=1 or data[0]['Id']!=image_id or data[0]['Os']!='linux' or data[0]['Architecture']!='amd64':raise ValueError('image identity/platform mismatch')
 if BASE not in dockerfile.read_text():raise ValueError('Dockerfile base is not pinned')
 result={'schema':1,'image_id':image_id,'base_child_digest':BASE,'dockerfile_sha256':sha(dockerfile),'build_log_sha256':sha(build_log),'packages_sha256':sha(packages) if packages else None,'image_config_sha256':hashlib.sha256(json.dumps(data[0],sort_keys=True,separators=(',',':')).encode()).hexdigest(),'image_inspection':data[0],'claim':'Frozen actual local image identity; apt rebuild is not byte reproducible without snapshot/deb pins'}
 output.write_text(json.dumps(result,indent=2)+'\n');return result
if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--image-id',required=True)
 for n in ['dockerfile','build-log','output']:p.add_argument('--'+n,type=pathlib.Path,required=True)
 p.add_argument('--packages',type=pathlib.Path)
 a=p.parse_args();capture(a.image_id,a.dockerfile,a.build_log,a.packages,a.output)
