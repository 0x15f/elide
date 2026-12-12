<?php

declare(strict_types=1);
use App\ElideProbe\AlternateRoot;
use App\ElideProbe\GraphLeaf;
use App\ElideProbe\GraphRoot;
use App\ElideProbe\Leaf;
use App\ElideProbe\MethodTarget;
use App\ElideProbe\ProbeController;
use App\ElideProbe\ProbeFacade;
use App\ElideProbe\Root;
use App\ElideProbe\Stage;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Project;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: prepare.php APP_ROOT production|instrumented');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['production', 'instrumented', 'lazy-production', 'lazy-instrumented'], true)) {
    throw new RuntimeException('Invalid preparation mode.');
}
require $root.'/vendor/autoload.php';
$compiler = (new ReflectionClass(Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Compiler did not come from installed Composer package.');
}
$lazy = str_starts_with($mode, 'lazy-');
$intrinsics = ['framework.stock-helpers', 'graphs.stages', 'graphs.pure'];
if ($lazy) {
    $intrinsics[] = 'controllers.lazy';
}
$config = new Configuration($root, sources: ['app/ElideProbe'], output: '.elide-'.$mode,
    classes: [GraphRoot::class, GraphLeaf::class, Root::class, AlternateRoot::class, Leaf::class, MethodTarget::class, Stage::class, ProbeController::class, ProbeFacade::class],
    passes: ['container', 'methods', 'controllers', 'facades', 'pipelines', 'routes', 'graphs'], intrinsics: $intrinsics);
Project::load($config, false);
$manifest = (new Compiler)->run($config);
echo json_encode(['mode' => $mode, 'artifact' => $root.'/.elide-'.$mode, 'manifest_sha256' => hash_file('sha256', $root.'/.elide-'.$mode.'/manifest.json'), 'compiler_file' => $compiler, 'intrinsics' => $manifest['intrinsics'], 'diagnostics' => $manifest['diagnostics']], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
