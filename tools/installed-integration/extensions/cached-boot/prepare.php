<?php

declare(strict_types=1);
use App\CachedBootProbe\Controller;
use App\CachedBootProbe\Value;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Project;
use Illuminate\Contracts\Http\Kernel;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: prepare.php APP_ROOT production|lazy-production');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['production', 'lazy-production', 'diagnostic'], true)) {
    throw new RuntimeException('Invalid mode');
}
putenv('ELIDE_CACHED_BOOT_MODE=native');
$loader = require $root.'/vendor/autoload.php';
if (! $loader->isClassMapAuthoritative()) {
    throw new RuntimeException('Authoritative Composer classmap required');
}
$compiler = (new ReflectionClass(Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Installed package compiler required');
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->configurationIsCached() || ! $app->routesAreCached()) {
    throw new RuntimeException('Compile the real cached app');
}
$intrinsics = ['framework.stock-helpers', 'graphs.stages', 'graphs.pure'];
if ($mode !== 'production') {
    $intrinsics[] = 'controllers.lazy';
}
$output = match ($mode) {
    'production' => '.elide-cached-boot', 'lazy-production' => '.elide-cached-boot-lazy', 'diagnostic' => '.elide-cached-boot-diagnostic'
};
$config = new Configuration($root, sources: ['app/CachedBootProbe'], output: $output,
    classes: [Value::class, Controller::class],
    passes: ['container', 'methods', 'controllers', 'routes', 'graphs'], intrinsics: $intrinsics);
Project::load($config, false);
$manifest = (new Compiler)->run($config, application: $app);
$source = file_get_contents($root.'/'.$output.'/ControllerDispatcher.php');
if (! str_contains($source, "case 'App\\\\CachedBootProbe\\\\Controller::show':")) {
    throw new RuntimeException('Eligible controller case missing');
}
if (str_contains($source, "case 'App\\\\CachedBootProbe\\\\FallbackController::show':")) {
    throw new RuntimeException('Static fallback unexpectedly specialized');
}
echo json_encode(['mode' => $mode, 'intrinsics' => $manifest['intrinsics'],
    'manifest_sha256' => hash_file('sha256', $root.'/'.$output.'/manifest.json'),
    'controller_sha256' => hash_file('sha256', $root.'/'.$output.'/ControllerDispatcher.php'),
    'installed_compiler' => true, 'real_cached_application' => true,
    'eligible_case_present' => true, 'static_fallback_case_absent' => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
