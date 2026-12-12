<?php

declare(strict_types=1);

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('APP_ROOT required');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['production', 'instrumented'], true)) {
    throw new RuntimeException('Invalid mode');
}
require $root.'/vendor/autoload.php';
$compiler = (new ReflectionClass(Elide\Compiler\Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Installed compiler required');
}
$config = new Elide\Configuration(
    $root,
    sources: ['app/ElideCompat'],
    output: '.elide-compat-'.$mode,
    classes: [
        App\ElideCompat\CompatController::class,
        App\ElideCompat\Stage::class,
        App\ElideCompat\Input::class,
        App\ElideCompat\ScopedToken::class,
        App\ElideCompat\Record::class,
        App\ElideCompat\LiveValue::class,
        App\ElideCompat\Policy::class,
    ],
    passes: ['container', 'methods', 'controllers', 'pipelines', 'routes', 'validators'],
    intrinsics: ['framework.stock-helpers'],
);
Elide\Project::load($config, false);
$manifest = (new Elide\Compiler\Compiler)->run($config);
echo json_encode([
    'mode' => $mode,
    'artifact' => $root.'/.elide-compat-'.$mode,
    'manifest_sha256' => hash_file('sha256', $root.'/.elide-compat-'.$mode.'/manifest.json'),
    'compiler_file' => $compiler,
    'diagnostics' => $manifest['diagnostics'],
], JSON_THROW_ON_ERROR), PHP_EOL;
