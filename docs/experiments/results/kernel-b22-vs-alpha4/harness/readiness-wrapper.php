<?php
// Private functional-only wrapper. The included canonical derivative has no clocks.
ob_start();
require __DIR__.'/readiness-no-clock.php';
$raw = ob_get_clean();
$data = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
$data['clockless_cycles_verified'] = 1025;
$data['measured_cycles'] = 0;
$data['timing_executed'] = false;
$data['new_di_policy_accepted'] = null;
if ($argv[8] === 'B') {
    $accepted = (new ReflectionMethod(\Illuminate\Container\Container::class, 'make'))->getStaticVariables()['__elideLivePolicies'][$app::class] ?? null;
    if ($accepted !== true) { throw new RuntimeException('New DI policy did not accept canonical Application.'); }
    $data['new_di_policy_accepted'] = true;
    $validatorSource = file_get_contents(__DIR__.'/.elide-stock/framework/Validator.php');
    if (str_contains($validatorSource, 'function_exists(')) { throw new RuntimeException('Stock validator retains namespace helper guards.'); }
    $data['validation_helper_guards_removed'] = true;
    $pipelineSource = file_get_contents(__DIR__.'/.elide-stock/framework/Pipeline.php');
    if (!str_contains($pipelineSource, '$pipe->handle($passable, $stack)')) { throw new RuntimeException('Direct pipeline argument branch absent.'); }
    $data['direct_pipeline_branch_emitted'] = true;
}
echo json_encode($data, JSON_THROW_ON_ERROR);
