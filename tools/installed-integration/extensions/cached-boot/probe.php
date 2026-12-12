<?php

declare(strict_types=1);
use App\CachedBootProbe\Value;
use Elide\Generated\ControllerDispatcher;
use Elide\Runtime\Artifact;
use ElideDiscoveryProbe\DeferredProvider;
use ElideDiscoveryProbe\EagerProvider;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Http\Request;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: probe.php APP_ROOT native|production');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['native', 'production', 'lazy-production', 'diagnostic'], true)) {
    throw new RuntimeException('Invalid mode');
}
putenv('ELIDE_CACHED_BOOT_MODE='.$mode);
$loader = require $root.'/vendor/autoload.php';
if (! $loader->isClassMapAuthoritative()) {
    throw new RuntimeException('Authoritative Composer classmap required');
}
$GLOBALS['cached_boot_trace'] = [];
$GLOBALS['compat_hits'] = [];
$app = require $root.'/bootstrap/app.php';
$visibility = ['after_bootstrap' => [
    'definitions' => class_exists('Elide\\Generated\\ControllerDefinitions', false),
    'dispatcher' => class_exists('Elide\\Generated\\ControllerDispatcher', false),
]];
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$visibility['after_kernel_boot'] = [
    'definitions' => class_exists('Elide\\Generated\\ControllerDefinitions', false),
    'dispatcher' => class_exists('Elide\\Generated\\ControllerDispatcher', false),
];
if (! $app->configurationIsCached() || ! $app->routesAreCached()) {
    throw new RuntimeException('Real config and route caches required');
}
$discovered = $app->make(PackageManifest::class)->providers();
foreach ([EagerProvider::class, DeferredProvider::class] as $provider) {
    if (! in_array($provider, $discovered, true)) {
        throw new RuntimeException('Composer package provider discovery missing');
    }
}
foreach (['cached-boot-probe', 'cached-boot-fallback'] as $name) {
    if ($app['router']->getRoutes()->getByName($name) === null) {
        throw new RuntimeException('Fixture route absent from cached application');
    }
}
if (! ($app->getLoadedProviders()[EagerProvider::class] ?? false)) {
    throw new RuntimeException('Discovered eager provider not loaded');
}
$before = $GLOBALS['cached_boot_trace'];
if (in_array('deferred.register', $before, true)) {
    throw new RuntimeException('Deferred provider activated before demand');
}
if (! $app->isDeferredService('probe.deferred')) {
    throw new RuntimeException('Discovered deferred provider map missing');
}
$dispatcher = $app->make(Illuminate\Routing\Contracts\ControllerDispatcher::class);
$expected = $mode !== 'native' ? ControllerDispatcher::class : Illuminate\Routing\ControllerDispatcher::class;
if ($dispatcher::class !== $expected) {
    throw new RuntimeException('Dispatcher binding inactive');
}
$visibility['after_dispatcher_resolution'] = [
    'definitions' => class_exists('Elide\\Generated\\ControllerDefinitions', false),
    'dispatcher' => class_exists('Elide\\Generated\\ControllerDispatcher', false),
];
foreach (['after_bootstrap', 'after_kernel_boot'] as $stage) {
    $expectedVisible = $mode === 'production';
    if ($visibility[$stage] !== ['definitions' => $expectedVisible, 'dispatcher' => $expectedVisible]) {
        throw new RuntimeException('Controller declaration visibility mismatch at '.$stage);
    }
}
if ($visibility['after_dispatcher_resolution'] !== ['definitions' => $mode !== 'native', 'dispatcher' => $mode !== 'native']) {
    throw new RuntimeException('Controller lazy declaration did not activate');
}
$artifactEvidence = null;
if ($mode !== 'native') {
    $artifact = $root.'/'.(match ($mode) {
        'production' => '.elide-cached-boot', 'lazy-production' => '.elide-cached-boot-lazy', 'diagnostic' => '.elide-cached-boot-diagnostic'
    });
    $manifest = Artifact::verify($artifact, autoloadFramework: false);
    if (in_array('controllers.lazy', $manifest['intrinsics'], true) !== ($mode !== 'production')) {
        throw new RuntimeException('Incorrect lazy intrinsic');
    }
    $owner = new ReflectionClass($dispatcher);
    if ($owner->getFileName() !== realpath($artifact.'/ControllerDispatcher.php')) {
        throw new RuntimeException('Generated dispatcher ownership mismatch');
    }
    $artifactEvidence = ['normal_verified' => true, 'controller_sha256' => hash_file('sha256', $artifact.'/ControllerDispatcher.php'), 'intrinsics' => $manifest['intrinsics']];
}
$responses = [];
foreach (['discovered', 'rebound'] as $label) {
    if ($label === 'rebound') {
        $app->bind(Value::class, fn () => new Value('rebound'));
    }
    $request = Request::create('/cached-boot-probe', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    $response = $kernel->handle($request);
    $responses[] = ['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)];
    $kernel->terminate($request, $response);
}
$expectedResponses = array_map(static fn ($label) => ['status' => 200, 'body' => ['value' => $label, 'deferred' => 'deferred-value']], ['discovered', 'rebound']);
if ($responses !== $expectedResponses) {
    throw new RuntimeException('Cached HTTP/provider/rebind behavior mismatch');
}
$request = Request::create('/cached-boot-fallback', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
$response = $kernel->handle($request);
$fallback = ['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)];
$kernel->terminate($request, $response);
if ($fallback !== ['status' => 200, 'body' => ['value' => 'rebound', 'fallback' => 'static-action-native-fallback']]) {
    throw new RuntimeException('Static action fallback mismatch');
}
$trace = $GLOBALS['cached_boot_trace'];
if (array_count_values($trace) !== ['eager.register' => 1, 'eager.boot' => 1, 'deferred.register' => 1, 'deferred.boot' => 1]) {
    throw new RuntimeException('Provider activation order/count mismatch');
}
echo json_encode(['schema_version' => 1, 'mode' => $mode, 'authoritative' => true, 'config_cached' => true, 'routes_cached' => true,
    'dispatcher' => $dispatcher::class, 'behavior' => $responses, 'fallback' => $fallback, 'provider_trace' => $trace,
    'diagnostic_counters' => $GLOBALS['compat_hits'], 'php' => PHP_VERSION, 'framework' => Application::VERSION,
    'declaration_visibility' => $visibility, 'artifact' => $artifactEvidence,
    'claim_boundary' => 'Controlled discovered/deferred provider fixture only; no all-provider conformance or performance claim.'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
