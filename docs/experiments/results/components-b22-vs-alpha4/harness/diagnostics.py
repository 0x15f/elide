"""Private separate compiler-instrumented artifacts prove actual component path execution; no clocks."""
from pathlib import Path
import importlib.util,json,shutil,subprocess
BASE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('runner',BASE/'run.py');runner=importlib.util.module_from_spec(spec);spec.loader.exec_module(runner)
out=BASE/'artifacts-attempt1';frozen=runner.read(out/'prepared.json');proof=BASE/'component-invocation-proof';runner.require(not proof.exists(),'Preserve diagnostic attempt; no retry.');proof.mkdir()
runner.verify(out,frozen)
settings={
    'D':('src/Compiler/LiveInstanceCompiler.php','ELIDE_COMPONENT_DI_HITS','return $this->instances[$abstract];',1),
    'V':('src/Compiler/ValidationSuccessRecipe.php','ELIDE_COMPONENT_VALIDATION_HITS','    return true;\n}\nSOURCE));',1),
    'P':('src/Compiler/PipelineDirectArguments.php','ELIDE_COMPONENT_PIPELINE_HITS','$carry = $pipe->handle($passable, $stack);',2),
}
prepare='<?php $root = realpath($argv[1]); require $root."/vendor/autoload.php"; require $argv[2]; $config = new \\Elide\\Configuration($root, output: ".elide-stock", passes: ["container","methods","controllers","routes","pipelines","events","jobs","validators","graphs"], intrinsics: ["framework.stock-helpers","http.middleware"]); \\Elide\\Project::load($config, false);$metadata = new \\Illuminate\\Container\\Container;$metadata->bind("ApplicationBenchmark\\\\Port","ApplicationBenchmark\\\\Leaf"); (new \\Elide\\Compiler\\Compiler)->run($config, application: $metadata); echo json_encode(["compiled"=>true],JSON_THROW_ON_ERROR);'
(proof/'prepare-instrumented.php').write_text(prepare)
summaries=[];runner.write(out/'component-diagnostics.json',{'status':'STARTED','timing_executed':False,'components':summaries})
for arm,(relative,key,needle,count) in settings.items():
    directory=proof/arm;directory.mkdir();sdk=Path(frozen['sdk'][arm]['root']);original=(sdk/relative).read_text();marker='$GLOBALS["'+key+'"] = ($GLOBALS["'+key+'"] ?? 0) + 1; '
    runner.require(original.count(needle)==count,'Diagnostic source shape changed: '+arm)
    if arm=='V':modified=original.replace(needle,'    '+marker+needle.lstrip(),1)
    else:modified=original.replace(needle,marker+needle)
    runner.require(modified.replace(marker,'')==original,'Instrumentation changes more than counter insertions.')
    instrumented=directory/Path(relative).name;instrumented.write_text(modified)
    root=directory/'fixture';runner.create_fixture(root,sdk)
    command=[frozen['plan']['php'],str(proof/'prepare-instrumented.php'),str(root),str(instrumented)]
    proc=subprocess.run(command,capture_output=True,timeout=300);(directory/'prepare.stdout').write_bytes(proc.stdout);(directory/'prepare.stderr').write_bytes(proc.stderr)
    runner.require(proc.returncode==0 and proc.stderr==b'','Diagnostic compilation failed; preserve and stop: '+arm)
    wrapper=root/'diagnostic-wrapper.php';wrapper.write_text('<?php ob_start(); require __DIR__."/readiness-wrapper.php"; $data = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR); $hits = $GLOBALS["'+key+'"] ?? 0; if (!is_int($hits) || $hits < 1025) { throw new RuntimeException("Component path did not execute"); } $data["actual_component_path_hits"] = $hits; echo json_encode($data, JSON_THROW_ON_ERROR);')
    command=[frozen['plan']['php'],*runner.FLAGS,str(wrapper),'stock','full','native','graphs','transient','0',str(sdk),arm]
    proc=subprocess.run(command,capture_output=True,timeout=300);(directory/'readiness.stdout').write_bytes(proc.stdout);(directory/'readiness.stderr').write_bytes(proc.stderr)
    runner.require(proc.returncode==0 and proc.stderr==b'','Diagnostic functional run failed; preserve and stop: '+arm)
    data=json.loads(proc.stdout);runner.require(data['timing_executed'] is False and data['measured_cycles']==0 and data['clockless_cycles_verified']==1025,'Diagnostic unexpectedly timed.')
    summary={'arm':arm,'status':'PASS','clockless_cycles':1025,'actual_component_path_hits':data['actual_component_path_hits'],'compiler_original_sha256':runner.sha(sdk/relative),'compiler_instrumented_sha256':runner.sha(instrumented),'counter_insertions':count,'counter_removal_restores_exact_source':True,'instrumented_artifact':runner.snapshot(root/'.elide-stock'),'raw_stdout_sha256':runner.sha(directory/'readiness.stdout'),'raw_stderr_sha256':runner.sha(directory/'readiness.stderr'),'timed_artifacts_modified':False};summaries.append(summary);runner.write(out/'component-diagnostics.json',{'status':'RUNNING','timing_executed':False,'components':summaries})
    print(arm+' actual path PASS: '+str(data['actual_component_path_hits']),flush=True)
runner.verify(out,frozen);runner.write(out/'component-diagnostics.json',{'status':'PASS','timing_executed':False,'measured_cycles':0,'components':summaries,'prepared_sha256':runner.sha(out/'prepared.json'),'timed_artifacts_modified':False})
print('All component invocation proofs PASS; no timing.',flush=True)
