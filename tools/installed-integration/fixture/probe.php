<?php

declare(strict_types=1);

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: probe.php APP_ROOT native|production|instrumented');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['native', 'production', 'instrumented'], true)) { throw new RuntimeException('Invalid probe mode.'); }
require $root.'/vendor/autoload.php';
$GLOBALS['elide_probe_trace'] = [];
$GLOBALS['__elide_integration_hits'] = [];
$GLOBALS['__elide_probe_hits'] = [];
if ($mode !== 'native') {
    require $root.'/.elide-'.$mode.'/autoload.php';
}
$type = $mode === 'native' ? \Illuminate\Foundation\Application::class : \Elide\Generated\Application::class;
$app = $type::configure(basePath: $root)->withRouting(using: static function () use ($root) { require $root.'/routes/elide-probe.php'; })
    ->withMiddleware(static function ($middleware) { $middleware->append(\App\ElideProbe\Stage::class); })
    ->withExceptions()->create();
$app->bind(\App\ElideProbe\Port::class, \App\ElideProbe\Alpha::class);
$app->bind('elide.probe', \App\ElideProbe\Alpha::class);
$app->scoped(\App\ElideProbe\ScopedValue::class);
if ($mode !== 'native') {
    $app->bind(\Illuminate\Routing\Contracts\ControllerDispatcher::class, \Elide\Generated\ControllerDispatcher::class);
}
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
$app['config']->set('app.debug', false);
$GLOBALS['elide_probe_trace'] = [];
function snapshot(): array { return ['integration' => $GLOBALS['__elide_integration_hits'], 'probe' => $GLOBALS['__elide_probe_hits']]; }
$warmGraph = $app->make(\App\ElideProbe\GraphRoot::class);
unset($warmGraph);
$behavior = [];
$snapshots = [];
$GLOBALS['__elide_integration_hits'] = [];
$GLOBALS['__elide_probe_hits'] = []; // Exclude boot from eligible evidence.
$behavior['direct'] = $app->make(\App\ElideProbe\Root::class)->value();
$behavior['method'] = $app->call([new \App\ElideProbe\MethodTarget, 'methodProbe']);
$behavior['facade-cold'] = \App\ElideProbe\ProbeFacade::value();
$behavior['facade-warm'] = \App\ElideProbe\ProbeFacade::value();
$behavior['graph'] = $app->make(\App\ElideProbe\GraphRoot::class)->leaf->label;
$snapshots['eligible'] = snapshot();
$eligibleCounts = $GLOBALS['__elide_integration_hits'];
$GLOBALS['__elide_integration_hits'] = [];
$GLOBALS['__elide_probe_hits'] = []; // Separate fallback phase.
$behavior['override'] = $app->makeWith(\App\ElideProbe\Root::class, ['leaf' => new \App\ElideProbe\Leaf('override')])->value();
$snapshots['constructor-override-fallback'] = snapshot();
$app->bindMethod(\App\ElideProbe\MethodTarget::class.'@methodProbe', static fn () => ['method-rebound']);
$behavior['method-rebound'] = $app->call([new \App\ElideProbe\MethodTarget, 'methodProbe']);
$snapshots['method-rebound-fallback'] = snapshot();
$app->resolving(\App\ElideProbe\GraphLeaf::class, static function () { $GLOBALS['elide_probe_trace'][] = ['graph-callback']; });
$behavior['graph-mutated'] = $app->make(\App\ElideProbe\GraphRoot::class)->leaf->label;
$snapshots['graph-fallback'] = snapshot();
$dynamicFacadeMethod = 'fallback'.'Value';
$behavior['facade-fallback'] = \App\ElideProbe\ProbeFacade::{$dynamicFacadeMethod}();
eval(<<<'RUNTIME'
namespace App\ElideProbe;
final class RuntimeRoot { public function __construct(public \App\ElideProbe\Leaf $leaf) {} }
final class RuntimeController extends \Illuminate\Routing\Controller { public function runtimeAction() { return 'runtime-action'; } }
final class RuntimeStage { public function handle($value, $next) { return $next($value.'|runtime-stage'); } }
RUNTIME);

$behavior['runtime-root'] = $app->make(\App\ElideProbe\RuntimeRoot::class)->leaf->label;
$runtimeRoute = new \Illuminate\Routing\Route('GET', '/runtime-action', static fn () => null);
$runtimeRoute->bind(\Illuminate\Http\Request::create('/runtime-action'));
$behavior['runtime-route'] = $app->make(\Illuminate\Routing\Contracts\ControllerDispatcher::class)->dispatch($runtimeRoute, new \App\ElideProbe\RuntimeController, 'runtimeAction');
$behavior['runtime-pipeline'] = (new \Illuminate\Pipeline\Pipeline($app))->send('runtime')->through([new \App\ElideProbe\RuntimeStage])->thenReturn();
$snapshots['dynamic-fallbacks'] = snapshot();
$fallbackCounts = $GLOBALS['__elide_integration_hits'];
$GLOBALS['__elide_integration_hits'] = [];
$GLOBALS['__elide_probe_hits'] = []; // Separate eligible HTTP phase.
$responses = [];
foreach (['/elide-probe', '/elide-probe?invalid=1', '/elide-probe?deny=1', '/elide-probe?error=1'] as $uri) {
    $request = \Illuminate\Http\Request::create($uri, 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    $response = $kernel->handle($request);
    $responses[] = [$response->getStatusCode(), json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR), $response->headers->get('X-Elide-Probe')];
    $kernel->terminate($request, $response);
    $app->forgetScopedInstances();
}
$snapshots['http'] = snapshot();
foreach ($GLOBALS['__elide_integration_hits'] as $key => $count) {
    $eligibleCounts[$key] = ($eligibleCounts[$key] ?? 0) + $count;
}
$GLOBALS['__elide_integration_hits'] = [];
$GLOBALS['__elide_probe_hits'] = []; // Mutation phase cannot credit eligibility.
$app->bind(\App\ElideProbe\Port::class, \App\ElideProbe\Beta::class);
$app->when(\App\ElideProbe\AlternateRoot::class)->needs(\App\ElideProbe\Port::class)->give(\App\ElideProbe\Alpha::class);
$app->resolving(\App\ElideProbe\Root::class, static function ($value) { $GLOBALS['elide_probe_trace'][] = ['resolving', $value->value()]; });
$behavior['binding-mutated'] = $app->make(\App\ElideProbe\Root::class)->value();
$behavior['contextual'] = $app->make(\App\ElideProbe\AlternateRoot::class)->value();
\App\ElideProbe\ProbeFacade::swap(new \App\ElideProbe\Beta);
$behavior['facade-swapped'] = \App\ElideProbe\ProbeFacade::value();
$request = \Illuminate\Http\Request::create('/elide-probe', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
$response = $kernel->handle($request);
$responses[] = [$response->getStatusCode(), json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR), $response->headers->get('X-Elide-Probe')];
$kernel->terminate($request, $response);
$app->forgetScopedInstances();
$snapshots['mutated'] = snapshot();
$behavior['responses'] = $responses;
$behavior['trace'] = $GLOBALS['elide_probe_trace'];
if (array_column($responses, 0) !== [200, 422, 403, 500, 200] || $behavior['direct'] !== ['leaf', 'alpha'] || $behavior['override'] !== ['override', 'alpha'] || $behavior['binding-mutated'] !== ['leaf', 'beta'] || $behavior['contextual'] !== ['leaf', 'alpha'] || $behavior['facade-swapped'] !== 'beta' || $behavior['method-rebound'] !== ['method-rebound']) {
    throw new RuntimeException('Fixture control behavior failed.');
}
$scopeIds = array_values(array_map(static fn (array $entry): int => $entry[2], array_filter($GLOBALS['elide_probe_trace'], static fn (array $entry): bool => $entry[0] === 'controller')));
if ($scopeIds !== [1, 2, 3, 4, 5]) {
    throw new RuntimeException('Request scopes were reused or skipped across exception recovery.');
}
$behavior['scope_ids'] = $scopeIds;
$classes = [];
foreach ([\Elide\Compiler\Compiler::class, $app::class, \App\ElideProbe\Root::class, \App\ElideProbe\MethodTarget::class, \App\ElideProbe\GraphRoot::class, \App\ElideProbe\ProbeController::class, \App\ElideProbe\Stage::class, \App\ElideProbe\ProbeFacade::class, \Illuminate\Pipeline\Pipeline::class, \Illuminate\Support\Facades\Facade::class, \Illuminate\Routing\Controller::class, \Illuminate\Routing\ControllerDispatcher::class] as $class) {
    $reflection = new ReflectionClass($class);
    $file = $reflection->getFileName();
    $classes[$class] = ['file' => $file,'generated' => $mode !== 'native' && str_starts_with($file, $root.'/.elide-'.$mode.'/')];
}
if ($mode !== 'native') {
    $class = \Elide\Generated\ControllerDispatcher::class;
    $file = (new ReflectionClass($class))->getFileName();
    $classes[$class] = ['file' => $file, 'generated' => str_starts_with($file, $root.'/.elide-'.$mode.'/')];
}
$compiler = (new ReflectionClass(\Elide\Compiler\Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Probe bypassed installed Composer package.');
}
echo json_encode(['behavior' => $behavior,'evidence' => ['mode' => $mode,'php_version' => PHP_VERSION,'framework_version' => \Illuminate\Foundation\Application::VERSION,'installed_elide_file' => $compiler,'artifact_dir' => $mode === 'native' ? null : $root.'/.elide-'.$mode,'classes' => $classes,'counters' => ['eligible' => $eligibleCounts,'fallback' => $fallbackCounts],'snapshots' => $snapshots]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
