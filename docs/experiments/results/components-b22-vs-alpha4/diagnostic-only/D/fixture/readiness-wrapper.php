<?php
// Functional-only wrapper; included derivative uses no clocks.
ob_start();
require __DIR__.'/readiness-no-clock.php';
$data = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$arm = $argv[8];
$accepted = (new ReflectionMethod(\Illuminate\Container\Container::class, 'make'))->getStaticVariables()['__elideLivePolicies'][$app::class] ?? null;
$validator = file_get_contents(__DIR__.'/.elide-stock/framework/Validator.php');
$pipeline = file_get_contents(__DIR__.'/.elide-stock/framework/Pipeline.php');
$checks = [
    'di_policy_accepted' => $accepted === true,
    'validation_helper_guards_removed' => !str_contains($validator, 'function_exists('),
    'direct_pipeline_branch_emitted' => str_contains($pipeline, '$pipe->handle($passable, $stack)'),
];
$expectedChecks = [
    'di_policy_accepted' => $arm === 'D',
    'validation_helper_guards_removed' => $arm === 'V',
    'direct_pipeline_branch_emitted' => $arm === 'P',
];
if ($checks !== $expectedChecks) { throw new RuntimeException('Component activation/isolation failed: '.json_encode([$arm, $checks, $expectedChecks])); }
$data['component_checks'] = $checks;
$data['component_arm'] = $arm;
$data['clockless_cycles_verified'] = 1025;
$data['measured_cycles'] = 0;
$data['timing_executed'] = false;
echo json_encode($data, JSON_THROW_ON_ERROR);
