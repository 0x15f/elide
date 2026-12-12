<?php

declare(strict_types=1);

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: prepare.php APP_ROOT production|diagnostic');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['production', 'diagnostic'], true)) {
    throw new RuntimeException('Invalid mode');
}
require $root.'/vendor/autoload.php';
require $root.'/app/ElideEventsJobs/Fixture.php';
$compiler = (new ReflectionClass(\Elide\Compiler\Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Installed compiler required');
}
$config = new \Elide\Configuration(
    $root,
    sources: ['app/ElideEventsJobs'],
    output: '.elide-ej-'.$mode,
    classes: [
        \App\ElideEventsJobs\Payload::class,
        \App\ElideEventsJobs\Dependency::class,
        \App\ElideEventsJobs\Listener::class,
        \App\ElideEventsJobs\QueuedListener::class,
        \App\ElideEventsJobs\Work::class,
        \App\ElideEventsJobs\WorkMiddleware::class,
    ],
    passes: ['container', 'methods', 'pipelines', 'events', 'jobs'],
    intrinsics: ['framework.stock-helpers'],
);
\Elide\Project::load($config, false);
$manifest = (new \Elide\Compiler\Compiler)->run($config);
$directory = $root.'/.elide-ej-'.$mode;
\Elide\Runtime\Artifact::verify($directory);
echo json_encode([
    'mode' => $mode,
    'artifact' => $directory,
    'compiler_file' => $compiler,
    'diagnostics' => $manifest['diagnostics'],
    'manifest_sha256' => hash_file('sha256', $directory.'/manifest.json'),
    'artifacts' => $manifest['artifacts'],
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
