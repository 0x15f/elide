"""Generate concrete readiness config from trusted workflow inputs, no shell eval."""
import argparse,json,os,pathlib,re,shutil,hashlib

def configure(checkout,work,prereg,candidate,experiment,image,export):
 checkout=pathlib.Path(checkout).resolve();work=pathlib.Path(work)
 for s in [prereg,candidate]:
  if re.fullmatch('[a-f0-9]{40}',s) is None:raise ValueError('full immutable commit required')
 if re.fullmatch('[a-z0-9][a-z0-9-]{5,63}',experiment) is None:raise ValueError('invalid experiment')
 if not work.is_absolute() or work.exists():raise ValueError('fresh absolute work required')
 export=pathlib.Path(export)
 if not export.is_absolute() or export.resolve().is_relative_to(work.resolve()):raise ValueError('export must be absolute and outside work')
 if any(p.is_symlink() for p in checkout.rglob('*')):raise ValueError('checkout symlinks unsupported; do not dereference host paths')
 work.mkdir(parents=True);shutil.copytree(checkout,work/'checkout',symlinks=False)
 protocol=work/'checkout/tools/confirmation';integration=protocol/'oci'
 metadata={k:os.environ[k] for k in ['GITHUB_ACTIONS','GITHUB_REPOSITORY','GITHUB_RUN_ATTEMPT','GITHUB_RUN_ID','GITHUB_WORKFLOW_SHA','GITHUB_WORKFLOW_REF','ImageOS','ImageVersion']}
 if metadata['GITHUB_RUN_ATTEMPT']!='1':raise ValueError('first attempt only')
 c={'mode':'readiness','work':str(work),'image_id':image,'dockerfile_sha256':hashlib.sha256((integration/'Dockerfile.prototype').read_bytes()).hexdigest(),'protocol':str(protocol),'adapter':str(protocol/'prepare-adapter'),'integration':str(integration),'checkout':str(work/'checkout'),'originals':str(protocol/'originals'),'composer':str(work/'composer.phar'),'composer_sha256':'564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de','preregistration':prereg,'candidate':candidate,'plan_path':'tools/confirmation/plans/linux-readiness-v1.json','workflow_path':'.github/workflows/synthetic-confirmation-linux.yml','experiment':experiment,'metadata':metadata,'export':str(export)}
 (work/'config.json').write_text(json.dumps(c,indent=2)+'\n');return c
if __name__=='__main__':
 p=argparse.ArgumentParser()
 for n in ['checkout','work','prereg','candidate','experiment','image','export']:p.add_argument('--'+n,required=True)
 a=p.parse_args();configure(a.checkout,a.work,a.prereg,a.candidate,a.experiment,a.image,a.export)
