<?php

declare(strict_types=1);
use App\ElideProbe\Alpha;
use App\ElideProbe\AlternateRoot;
use App\ElideProbe\Beta;
use App\ElideProbe\GraphLeaf;
use App\ElideProbe\GraphRoot;
use App\ElideProbe\Leaf;
use App\ElideProbe\MethodTarget;
use App\ElideProbe\Port;
use App\ElideProbe\ProbeController;
use App\ElideProbe\ProbeFacade;
use App\ElideProbe\Root;
use App\ElideProbe\RuntimeController;
use App\ElideProbe\RuntimeRoot;
use App\ElideProbe\RuntimeStage;
use App\ElideProbe\ScopedValue;
use App\ElideProbe\Stage;
use Elide\Compiler\Compiler;
use Elide\Generated\ControllerDispatcher;
use Elide\Runtime\Artifact;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Facade;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: probe.php APP_ROOT native|production|instrumented');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['native', 'production', 'instrumented', 'lazy-production', 'lazy-instrumented'], true)) {
    throw new RuntimeException('Invalid probe mode.');
}
require $root.'/vendor/autoload.php';
$GLOBALS['elide_probe_trace'] = [];
$GLOBALS['__elide_integration_hits'] = [];
$GLOBALS['__elide_probe_hits'] = [];
if ($mode !== 'native') {
    require $root.'/.elide-'.$mode.'/autoload.php';
}

$lazy = str_starts_with($mode, 'lazy-');
$lazyEvidence = [];
$lazySymbols = static fn (): array => [
    'definitions' => class_exists('Elide\\Generated\\ControllerDefinitions', false),
    'dispatcher' => class_exists(ControllerDispatcher::class, false),
];
if ($lazy) {
    $lazyEvidence['after_activation'] = $lazySymbols();
}
$type = $mode === 'native' ? Application::class : Elide\Generated\Application::class;
$app = $type::configure(basePath: $root)->withRouting(using: static function () use ($root) {
    require $root.'/routes/elide-probe.php';
})
    ->withMiddleware(static function ($middleware) {
        $middleware->append(Stage::class);
    })
    ->withExceptions()->create();
$app->bind(Port::class, Alpha::class);
$app->bind('elide.probe', Alpha::class);
$app->scoped(ScopedValue::class);
if ($mode !== 'native') {
    $app->bind(Illuminate\Routing\Contracts\ControllerDispatcher::class, ControllerDispatcher::class);
}
if ($lazy) {
    $lazyEvidence['before_first_resolution'] = $lazySymbols();
    $firstDispatcher = $app->make(Illuminate\Routing\Contracts\ControllerDispatcher::class);
    $lazyEvidence['after_first_resolution'] = $lazySymbols();
    $lazyEvidence['bound_class'] = $firstDispatcher::class;
    $lazyEvidence['first_dispatcher_file'] = (new ReflectionClass($firstDispatcher))->getFileName();
    $lazyEvidence['first_definitions_file'] = (new ReflectionClass('Elide\\Generated\\ControllerDefinitions'))->getFileName();
    unset($firstDispatcher);
}
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app['config']->set('app.debug', false);
$GLOBALS['elide_probe_trace'] = [];
function snapshot(): array
{
    return ['integration' => $GLOBALS['__elide_integration_hits'], 'probe' => $GLOBALS['__elide_probe_hits']];
}
$warmGraph = $app->make(GraphRoot::class);
unset($warmGraph);
$behavior = [];
$snapshots = [];
$GLOBALS['__elide_integration_hits'] = [];
$GLOBALS['__elide_probe_hits'] = []; // Exclude boot from eligible evidence.
$behavior['direct'] = $app->make(Root::class)->value();
$behavior['method'] = $app->call([new MethodTarget, 'methodProbe']);
$behavior['facade-cold'] = ProbeFacade::value();
$behavior['facade-warm'] = ProbeFacade::value();
$behavior['graph'] = $app->make(GraphRoot::class)->leaf->label;
$snapshots['eligible'] = snapshot();
$eligibleCounts = $GLOBALS['__elide_integration_hits'];
$GLOBALS['__elide_integration_hits'] = [];
$GLOBALS['__elide_probe_hits'] = []; // Separate fallback phase.
$behavior['override'] = $app->makeWith(Root::class, ['leaf' => new Leaf('override')])->value();
$snapshots['constructor-override-fallback'] = snapshot();
$app->bindMethod(MethodTarget::class.'@methodProbe', static fn () => ['method-rebound']);
$behavior['method-rebound'] = $app->call([new MethodTarget, 'methodProbe']);
$snapshots['method-rebound-fallback'] = snapshot();
$app->resolving(GraphLeaf::class, static function () {
    $GLOBALS['elide_probe_trace'][] = ['graph-callback'];
});
$behavior['graph-mutated'] = $app->make(GraphRoot::class)->leaf->label;
$snapshots['graph-fallback'] = snapshot();
$dynamicFacadeMethod = 'fallback'.'Value';
$behavior['facade-fallback'] = ProbeFacade::{$dynamicFacadeMethod}();
eval(<<<'RUNTIME'
namespace App\ElideProbe;
final class RuntimeRoot { public function __construct(public \App\ElideProbe\Leaf $leaf) {} }
final class RuntimeController extends \Illuminate\Routing\Controller { public function runtimeAction() { return 'runtime-action'; } }
final class RuntimeStage { public function handle($value, $next) { return $next($value.'|runtime-stage'); } }
RUNTIME);

$behavior['runtime-root'] = $app->make(RuntimeRoot::class)->leaf->label;
$runtimeRoute = new Route('GET', '/runtime-action', static fn () => null);
$runtimeRoute->bind(Request::create('/runtime-action'));
$behavior['runtime-route'] = $app->make(Illuminate\Routing\Contracts\ControllerDispatcher::class)->dispatch($runtimeRoute, new RuntimeController, 'runtimeAction');
$behavior['runtime-pipeline'] = (new Pipeline($app))->send('runtime')->through([new RuntimeStage])->thenReturn();
$snapshots['dynamic-fallbacks'] = snapshot();
$fallbackCounts = $GLOBALS['__elide_integration_hits'];
$GLOBALS['__elide_integration_hits'] = [];
$GLOBALS['__elide_probe_hits'] = []; // Separate eligible HTTP phase.
$responses = [];
foreach (['/elide-probe', '/elide-probe?invalid=1', '/elide-probe?deny=1', '/elide-probe?error=1'] as $uri) {
    $request = Request::create($uri, 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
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
$app->bind(Port::class, Beta::class);
$app->when(AlternateRoot::class)->needs(Port::class)->give(Alpha::class);
$app->resolving(Root::class, static function ($value) {
    $GLOBALS['elide_probe_trace'][] = ['resolving', $value->value()];
});
$behavior['binding-mutated'] = $app->make(Root::class)->value();
$behavior['contextual'] = $app->make(AlternateRoot::class)->value();
ProbeFacade::swap(new Beta);
$behavior['facade-swapped'] = ProbeFacade::value();
$request = Request::create('/elide-probe', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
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
foreach ([Compiler::class, $app::class, Root::class, MethodTarget::class, GraphRoot::class, ProbeController::class, Stage::class, ProbeFacade::class, Pipeline::class, Facade::class, Controller::class, Illuminate\Routing\ControllerDispatcher::class] as $class) {
    $reflection = new ReflectionClass($class);
    $file = $reflection->getFileName();
    $classes[$class] = ['file' => $file, 'generated' => $mode !== 'native' && str_starts_with($file, $root.'/.elide-'.$mode.'/')];
}
if ($mode !== 'native') {
    $class = ControllerDispatcher::class;
    $file = (new ReflectionClass($class))->getFileName();
    $classes[$class] = ['file' => $file, 'generated' => str_starts_with($file, $root.'/.elide-'.$mode.'/')];
}
$compiler = (new ReflectionClass(Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Probe bypassed installed Composer package.');
}
if ($lazy) {
    $artifact = $root.'/.elide-'.$mode;
    $manifest = Artifact::verify($artifact);
    $lazyEvidence['intrinsics'] = $manifest['intrinsics'];
    $lazyEvidence['autoload_sha256'] = hash_file('sha256', $artifact.'/autoload.php');
    $lazyEvidence['controller_sha256'] = hash_file('sha256', $artifact.'/ControllerDispatcher.php');
    $lazyEvidence['normal_verified'] = true;
}
echo json_encode(['behavior' => $behavior, 'evidence' => ['mode' => $mode, 'php_version' => PHP_VERSION, 'framework_version' => Application::VERSION, 'installed_elide_file' => $compiler, 'artifact_dir' => $mode === 'native' ? null : $root.'/.elide-'.$mode, 'classes' => $classes, 'counters' => ['eligible' => $eligibleCounts, 'fallback' => $fallbackCounts], 'snapshots' => $snapshots, 'controllers_lazy' => $lazyEvidence]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
