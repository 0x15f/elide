<?php

declare(strict_types=1);

// Preparation only; run later in a fresh disposable installed scaffold.
$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: install.php APP_ROOT');
if (! is_file($root.'/bootstrap/app.php') || ! is_file($root.'/.cached-boot-owned') || trim(file_get_contents($root.'/.cached-boot-owned')) !== 'installed-cached-boot-v1' || file_exists($root.'/.cached-boot-extension')) {
    throw new RuntimeException('Fresh real Laravel scaffold required.');
}
foreach (['app/CachedBootProbe', 'packages/discovery-probe', 'routes/cached-boot-probe.php', 'bootstrap/app.cached-boot-original.php', 'elide-cached-boot.php'] as $target) {
    if (file_exists($root.'/'.$target) || is_link($root.'/'.$target)) {
        throw new RuntimeException('Fixture target already exists: '.$target);
    }
}
mkdir($root.'/app/CachedBootProbe', 0700, true);
mkdir($root.'/packages/discovery-probe/src', 0700, true);
file_put_contents($root.'/bootstrap/app.cached-boot-original.php', file_get_contents($root.'/bootstrap/app.php'));
$files = [
    'app/CachedBootProbe/Value.php' => <<<'PHP'
<?php
namespace App\CachedBootProbe;
final class Value { public function __construct(public string $label = 'original') {} }
PHP,
    'app/CachedBootProbe/Controller.php' => <<<'PHP'
<?php
namespace App\CachedBootProbe;
final class Controller extends \Illuminate\Routing\Controller {
    public function show(Value $value): array { return ['value' => $value->label, 'deferred' => app('probe.deferred')]; }
}
PHP,
    'app/CachedBootProbe/FallbackController.php' => <<<'PHP'
<?php
namespace App\CachedBootProbe;
final class FallbackController extends \Illuminate\Routing\Controller {
    public static function show(Value $value): array { return ['value' => $value->label, 'fallback' => 'static-action-native-fallback']; }
}
PHP,
    'packages/discovery-probe/composer.json' => <<<'JSON'
{"name":"elide-fixture/discovery-probe","version":"1.0.0","autoload":{"psr-4":{"ElideDiscoveryProbe\\":"src/"}},"extra":{"laravel":{"providers":["ElideDiscoveryProbe\\EagerProvider","ElideDiscoveryProbe\\DeferredProvider"]}}}
JSON,
    'packages/discovery-probe/src/EagerProvider.php' => <<<'PHP'
<?php
namespace ElideDiscoveryProbe;
final class EagerProvider extends \Illuminate\Support\ServiceProvider {
    public function register(): void {
        $GLOBALS['cached_boot_trace'][] = 'eager.register';
        $this->app->bind(\App\CachedBootProbe\Value::class, fn () => new \App\CachedBootProbe\Value('discovered'));
    }
    public function boot(): void { $GLOBALS['cached_boot_trace'][] = 'eager.boot'; }
}
PHP,
    'packages/discovery-probe/src/DeferredProvider.php' => <<<'PHP'
<?php
namespace ElideDiscoveryProbe;
final class DeferredProvider extends \Illuminate\Support\ServiceProvider implements \Illuminate\Contracts\Support\DeferrableProvider {
    public function register(): void {
        $GLOBALS['cached_boot_trace'][] = 'deferred.register';
        $this->app->singleton('probe.deferred', fn () => 'deferred-value');
    }
    public function boot(): void { $GLOBALS['cached_boot_trace'][] = 'deferred.boot'; }
    public function provides(): array { return ['probe.deferred']; }
}
PHP,
    'routes/cached-boot-probe.php' => <<<'PHP'
<?php
\Illuminate\Support\Facades\Route::get('/cached-boot-probe', [\App\CachedBootProbe\Controller::class, 'show'])->name('cached-boot-probe');
\Illuminate\Support\Facades\Route::get('/cached-boot-fallback', [\App\CachedBootProbe\FallbackController::class, 'show'])->name('cached-boot-fallback');
PHP,
    'bootstrap/app.php' => <<<'PHP'
<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

// Artisan and HTTP probe load this very same application definition.
$cachedBootMode = getenv('ELIDE_CACHED_BOOT_MODE') ?: 'native';
if (! in_array($cachedBootMode, ['native', 'production', 'lazy-production', 'diagnostic'], true)) { throw new RuntimeException('Invalid cached boot mode'); }
$cachedBootType = Application::class;
if ($cachedBootMode !== 'native') {
    $cachedBootArtifact = match ($cachedBootMode) { 'production' => '.elide-cached-boot', 'lazy-production' => '.elide-cached-boot-lazy', 'diagnostic' => '.elide-cached-boot-diagnostic' };
    require __DIR__.'/../'.$cachedBootArtifact.'/autoload.php';
    $cachedBootType = \Elide\Generated\Application::class;
}
$cachedBootApplication = $cachedBootType::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/cached-boot-probe.php', commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(static function (Middleware $middleware): void {})
    ->withExceptions(static function (Exceptions $exceptions): void {})
    ->create();
if ($cachedBootMode !== 'native') {
    $cachedBootApplication->bind(\Illuminate\Routing\Contracts\ControllerDispatcher::class, \Elide\Generated\ControllerDispatcher::class);
}
return $cachedBootApplication;
PHP,
    'elide-cached-boot.php' => <<<'PHP'
<?php
return ['sources' => ['app/CachedBootProbe'], 'output' => '.elide-cached-boot',
    'classes' => [\App\CachedBootProbe\Value::class, \App\CachedBootProbe\Controller::class],
    'passes' => ['container', 'methods', 'controllers', 'routes', 'graphs'],
    'intrinsics' => ['framework.stock-helpers', 'graphs.stages', 'graphs.pure']];
PHP,
];
foreach ($files as $name => $contents) {
    file_put_contents($root.'/'.$name, $contents."\n");
}
$composer = json_decode(file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$composer['repositories'][] = ['type' => 'path', 'url' => 'packages/discovery-probe', 'options' => ['symlink' => false]];
$composer['require']['elide-fixture/discovery-probe'] = '1.0.0';
file_put_contents($root.'/composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
file_put_contents($root.'/.cached-boot-extension', 'private-fixture-v1');
echo json_encode(['installed' => true, 'bootstrap_sha256' => hash_file('sha256', $root.'/bootstrap/app.php')], JSON_THROW_ON_ERROR), "\n";
