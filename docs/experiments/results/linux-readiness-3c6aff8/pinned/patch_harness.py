"""Deterministic startup/report-only patch of exact original formal harnesses."""
import argparse,json,re
from pathlib import Path
from approval_gate import require,sha
BASE=Path(__file__).resolve().parent
CANONICAL={"application.php":"64191b402fea03884339b7adc457bbe321b1f942410c5d9601fa31fd21b377ef","http.php":"f650bc0e1b750b950eeeed2d6126291739d3247b8ccd9dedf12a03803d1d094d"}
def expected(original,name,sdk_root):
    require(re.fullmatch(r'/[A-Za-z0-9_./-]+',sdk_root) is not None,'SDK path must be a safe absolute Linux path')
    if name=='http.php':
        anchor="echo json_encode(['address' => stream_socket_get_name($listener, false)"
        require(original.count(anchor)==1,'Original socket report anchor changed')
        result=original.replace(anchor,"echo json_encode(['formal_startup' => $formalProof, 'address' => stream_socket_get_name($listener, false)")
        require(result.count('$root = null;')==1,'Socket helper anchor changed')
        result=result.replace('$root = null;',(BASE/'artifact-template.txt').read_text()+'$root = null;')
        line="$row = loadHttp($url, $options['requests'], $options['concurrency'], $diagnostics);"
        require(result.count(line)==1,'Socket completed-client boundary changed')
        check="\n            $state['formal_startup']['timed_artifacts_after'] = $mode === 'native' ? [] : $formalSnapshot($root.'/.elide-'.$mode);\n            if ($state['formal_startup']['timed_artifacts_after'] !== $state['formal_startup']['timed_artifacts_before']) { throw new RuntimeException('Actual socket artifact changed.'); }"
        result=result.replace(line,line+check)
        require(result.count('Filesystem::remove($root);')==1,'Socket cleanup anchor changed')
        return result.replace('Filesystem::remove($root);','// Formal evidence: retain this owned fixture for postverification and upload.')
    require(name=='application.php','Unknown original harness')
    insertion=(BASE/'artifact-template.txt').read_text()+(BASE/'startup-template.txt').read_text().replace('SDK_ROOT_LITERAL',json.dumps(sdk_root))
    insertion+="$formalProof['fixture_root'] = __DIR__;\n$formalProof['timed_artifacts_before'] = $mode === 'native' ? [] : $formalSnapshot(__DIR__.'/.elide-'.$mode);\n"
    anchor='$samples = [];\nfor ($i = 0; $i < $requests; $i++) { $samples[] = $cycle(); }'
    require(original.count(anchor)==1,'Original kernel measure anchor changed')
    result=original.replace(anchor,insertion+anchor)
    report="echo json_encode(['mode' => $mode, 'constructor_ready'"
    require(result.count(report)==1,'Original kernel report anchor changed')
    post=" $formalProof['timed_artifacts_after'] = $mode === 'native' ? [] : $formalSnapshot(__DIR__.'/.elide-'.$mode);\nif ($formalProof['timed_artifacts_after'] !== $formalProof['timed_artifacts_before']) { throw new RuntimeException('Actual kernel artifact changed.'); }\n"
    result=result.replace(report,post+"echo json_encode(['formal_startup' => $formalProof, 'mode' => $mode, 'constructor_ready'")
    require(result.count('Filesystem::remove($root);')==1,'Kernel cleanup anchor changed')
    return result.replace('Filesystem::remove($root);','// Formal evidence: retain this owned fixture for postverification and upload.')
def apply(originals,destination,sdk_root):
    destination.mkdir(parents=True,exist_ok=True)
    for n,h in CANONICAL.items():
        require(sha(originals/n)==h,'Original harness SHA mismatch')
        p=destination/n;require(not p.exists(),'Patched harness already exists')
        p.write_text(expected((originals/n).read_text(),n,sdk_root))
if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--originals',type=Path,required=True);p.add_argument('--destination',type=Path,required=True);p.add_argument('--sdk-root',required=True);a=p.parse_args();apply(a.originals,a.destination,a.sdk_root)
