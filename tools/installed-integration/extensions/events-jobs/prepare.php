<?php

declare(strict_types=1);
use App\ElideEventsJobs\Dependency;
use App\ElideEventsJobs\Listener;
use App\ElideEventsJobs\Payload;
use App\ElideEventsJobs\QueuedListener;
use App\ElideEventsJobs\Work;
use App\ElideEventsJobs\WorkMiddleware;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Project;
use Elide\Runtime\Artifact;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: prepare.php APP_ROOT production|diagnostic');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['production', 'diagnostic'], true)) {
    throw new RuntimeException('Invalid mode');
}
require $root.'/vendor/autoload.php';
require $root.'/app/ElideEventsJobs/Fixture.php';
$compiler = (new ReflectionClass(Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Installed compiler required');
}
$config = new Configuration(
    $root,
    sources: ['app/ElideEventsJobs'],
    output: '.elide-ej-'.$mode,
    classes: [
        Payload::class,
        Dependency::class,
        Listener::class,
        QueuedListener::class,
        Work::class,
        WorkMiddleware::class,
    ],
    passes: ['container', 'methods', 'pipelines', 'events', 'jobs'],
    intrinsics: ['framework.stock-helpers'],
);
Project::load($config, false);
$manifest = (new Compiler)->run($config);
$directory = $root.'/.elide-ej-'.$mode;
Artifact::verify($directory);
echo json_encode([
    'mode' => $mode,
    'artifact' => $directory,
    'compiler_file' => $compiler,
    'diagnostics' => $manifest['diagnostics'],
    'manifest_sha256' => hash_file('sha256', $directory.'/manifest.json'),
    'artifacts' => $manifest['artifacts'],
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
