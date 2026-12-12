<?php

declare(strict_types=1);

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: prepare.php APP_ROOT production|instrumented');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['production', 'instrumented'], true)) { throw new RuntimeException('Invalid preparation mode.'); }
require $root.'/vendor/autoload.php';
$compiler = (new ReflectionClass(\Elide\Compiler\Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Compiler did not come from installed Composer package.');
}
$config = new \Elide\Configuration($root, sources: ['app/ElideProbe'], output: '.elide-'.$mode,
    classes: [\App\ElideProbe\GraphRoot::class, \App\ElideProbe\GraphLeaf::class, \App\ElideProbe\Root::class, \App\ElideProbe\AlternateRoot::class, \App\ElideProbe\Leaf::class, \App\ElideProbe\MethodTarget::class, \App\ElideProbe\Stage::class, \App\ElideProbe\ProbeController::class, \App\ElideProbe\ProbeFacade::class],
    passes: ['container', 'methods', 'controllers', 'facades', 'pipelines', 'routes', 'graphs'], intrinsics: ['framework.stock-helpers', 'graphs.stages', 'graphs.pure']);
\Elide\Project::load($config, false);
$manifest = (new \Elide\Compiler\Compiler)->run($config);
echo json_encode(['mode' => $mode, 'artifact' => $root.'/.elide-'.$mode,'manifest_sha256' => hash_file('sha256', $root.'/.elide-'.$mode.'/manifest.json'),'compiler_file' => $compiler,'diagnostics' => $manifest['diagnostics']], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
