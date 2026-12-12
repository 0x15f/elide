<?php

declare(strict_types=1);
use App\ElideCompat\CompatController;
use App\ElideCompat\Input;
use App\ElideCompat\LiveValue;
use App\ElideCompat\Policy;
use App\ElideCompat\Record;
use App\ElideCompat\ScopedToken;
use App\ElideCompat\Stage;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Project;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('APP_ROOT required');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['production', 'instrumented'], true)) {
    throw new RuntimeException('Invalid mode');
}
require $root.'/vendor/autoload.php';
$compiler = (new ReflectionClass(Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Installed compiler required');
}
$config = new Configuration(
    $root,
    sources: ['app/ElideCompat'],
    output: '.elide-compat-'.$mode,
    classes: [
        CompatController::class,
        Stage::class,
        Input::class,
        ScopedToken::class,
        Record::class,
        LiveValue::class,
        Policy::class,
    ],
    passes: ['container', 'methods', 'controllers', 'pipelines', 'routes', 'validators'],
    intrinsics: ['framework.stock-helpers'],
);
Project::load($config, false);
$manifest = (new Compiler)->run($config);
echo json_encode([
    'mode' => $mode,
    'artifact' => $root.'/.elide-compat-'.$mode,
    'manifest_sha256' => hash_file('sha256', $root.'/.elide-compat-'.$mode.'/manifest.json'),
    'compiler_file' => $compiler,
    'diagnostics' => $manifest['diagnostics'],
], JSON_THROW_ON_ERROR), PHP_EOL;
