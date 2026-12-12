<?php const ELIDE_BENCHMARK_VALIDATION_EXPECTED = true;
const ELIDE_BENCHMARK_VALIDATION_RESULTS_EXPECTED = true;
$start = hrtime(true);
require __DIR__.'/vendor/autoload.php';
$mode = $argv[1];
$smoke = $argv[2] === 'smoke';
$requests = (int) ($argv[6] ?? ($smoke ? 3 : 1800));
$resolution = $argv[3] === 'resolution';
$graphs = $argv[4] === 'graphs' && $mode !== 'constructors';
$stockHelpers = !in_array($mode, ['native', 'guarded', 'constructors'], true);
$cached = $argv[5] === 'cached';
$activationStart = hrtime(true);
if ($mode !== 'native') { require __DIR__.'/.elide-'.$mode.'/autoload.php'; }
$activation = hrtime(true) - $activationStart;
$type = $mode === 'native' ? \Illuminate\Foundation\Application::class : \Elide\Generated\Application::class;
$app = $type::configure(basePath: __DIR__)->withRouting(using: static function () {
    \Illuminate\Support\Facades\Route::post('/bench', \ApplicationBenchmark\Endpoint::class)->middleware(\ApplicationBenchmark\Hop::class.':2');
})->withMiddleware(function ($middleware) { $middleware->append(\ApplicationBenchmark\Hop::class); $middleware->validateCsrfTokens(except: ['bench']); })->withExceptions()->create();
$app->bind(\ApplicationBenchmark\Port::class, \ApplicationBenchmark\Leaf::class);
if ($cached) { $app->instance(\ApplicationBenchmark\Port::class, new \ApplicationBenchmark\Leaf); }
$sequence = 0;
$app->scoped(\ApplicationBenchmark\Scope::class, static function () use (&$sequence) { return new \ApplicationBenchmark\Scope(++$sequence); });
$app->make('events')->listen(\ApplicationBenchmark\Payload::class, \ApplicationBenchmark\Listener::class);
if ($mode !== 'native' && $mode !== 'di-only') { $app->bind(\Illuminate\Routing\Contracts\ControllerDispatcher::class, \Elide\Generated\ControllerDispatcher::class); }
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$setup = hrtime(true) - $start;
$hash = hash_init('sha256');
$expected = 0;
$cycle = static function () use ($app, $kernel, $hash, &$expected) {
    $start = hrtime(true);
    $request = \Illuminate\Http\Request::create('/bench', 'POST', ['name' => ' Example ', 'items' => [['count' => 1], ['count' => 2], ['count' => 3]]], server: ['HTTP_ACCEPT' => 'application/json']);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response); $app->forgetScopedInstances();
    $elapsed = hrtime(true) - $start;
    $expected++;
    $body = $response->getContent(); $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    if ($response->getStatusCode() !== 200 || $data !== ['name' => 'Example', 'counts' => [1, 2, 3], 'graph' => 4, 'scope' => $expected, 'hops' => 3, 'job' => $expected + 2, 'event' => [$expected + 2]]) { throw new RuntimeException('HTTP correctness or scope reset failed: '.$body); }
    hash_update($hash, $body);
    return $elapsed;
};
$pureReady = null;
$cachedReady = null;
$constructorReady = null;
$methodReady = null;
$graphReady = null;
$validationReady = null;
$validationResultsReady = null;
$pureCallbacks = [];
$cold = $cycle();
for ($i = 0; $i < ($smoke ? 8 : 1024); $i++) { $cycle(); }
if ($mode !== 'native') {
    foreach (['Illuminate\\Routing\\Controller' => 'Controller.php', 'Illuminate\\Routing\\ControllerDispatcher' => 'ControllerDispatcher.php', 'Illuminate\\Pipeline\\Pipeline' => 'Pipeline.php', 'Illuminate\\Events\\Dispatcher' => 'Dispatcher.php', 'Illuminate\\Bus\\Dispatcher' => 'BusDispatcher.php', 'Illuminate\\Validation\\Validator' => 'Validator.php'] as $class => $file) {
        $owner = (new ReflectionClass($class))->getFileName();
        if ($mode === 'di-only') {
            if (str_contains($owner, '/.elide-')) { throw new RuntimeException('DI-only control unexpectedly activated an SDK overlay: '.$class); }
        } elseif ($owner !== __DIR__.'/.elide-'.$mode.'/framework/'.$file) { throw new RuntimeException('Combined SDK pass did not activate: '.$class); }
    }
    if ($mode !== 'di-only' && ELIDE_BENCHMARK_VALIDATION_RESULTS_EXPECTED) {
        $validationResultsReady = ((new ReflectionMethod(\Illuminate\Validation\Validator::class, 'validated'))->getStaticVariables()['__elide_sdk'] ?? null) === true;
        if (!$validationResultsReady) { throw new RuntimeException('Validated result recipe did not activate during HTTP warmup.'); }
    }
    if ($mode !== 'di-only' && ELIDE_BENCHMARK_VALIDATION_EXPECTED) {
        $validator = $app->make('validator')->make(['name' => 'Example', 'items' => [1, 2, 3]], ['name' => 'required|string|min:2|max:30', 'items' => 'required|array']);
        $validationReady = method_exists($validator, '__elide_builtinSuccess') && (new ReflectionMethod($validator, '__elide_builtinSuccess'))->invoke($validator);
        if (!$validationReady) { throw new RuntimeException('Builtin validation success protocol did not activate.'); }
    }
    if ($resolution) {
        $resolutionPolicies = (new ReflectionClass($app))->getStaticPropertyValue('__elideResolutionPolicies');
        if (($resolutionPolicies[$app::class] ?? null) !== true) { throw new RuntimeException('Specialized service resolution did not activate.'); }
    }
    if ($graphs && $stockHelpers) {
        if (\Elide\Generated\GraphDefinition::POLICY['inline_stages'] !== in_array($mode, ['stages', 'pure', 'instances', 'di-only'], true)) { throw new RuntimeException('SDK graph stage control did not activate.'); }
        $graphPolicies = (new ReflectionClass($app))->getStaticPropertyValue('__elideGraphPolicies');
        $recipes = (new ReflectionClass(\Elide\Runtime\BindingRecipe::class))->getStaticPropertyValue('recipes');
        $binding = $app->getBindings()[\ApplicationBenchmark\Port::class]['concrete'];
        if (($graphPolicies[$app::class] ?? null) !== true || (!$cached && ($recipes[$binding] ?? null) !== [\ApplicationBenchmark\Port::class, \ApplicationBenchmark\Leaf::class])) { throw new RuntimeException('Executable graph binding recipe did not activate.'); }
        $graphReady = true;
    }
    if ($mode === 'pure') {
        $pureMethod = '__elidePure_'.substr(hash('sha256', \ApplicationBenchmark\Graph::class), 0, 20);
        if (! method_exists($app, $pureMethod)) { throw new RuntimeException('Pure graph plan was not emitted.'); }
        $pureReady = (new ReflectionMethod($app, $pureMethod))->invoke($app) instanceof \ApplicationBenchmark\Graph;
        if (! $pureReady && ! $cached) {
            foreach (['globalBeforeResolvingCallbacks', 'beforeResolvingCallbacks', 'globalResolvingCallbacks', 'resolvingCallbacks', 'globalAfterResolvingCallbacks', 'afterResolvingCallbacks'] as $property) {
                $pureCallbacks[$property] = array_keys((new ReflectionProperty($app, $property))->getValue($app));
            }
            throw new RuntimeException('Reference pure graph did not activate: '.json_encode($pureCallbacks));
        }
    }
    if (in_array($mode, ['instances', 'di-only'], true)) {
        $branchMethod = '__elideCached_'.substr(hash('sha256', \ApplicationBenchmark\Branch::class), 0, 20);
        $rootMethod = '__elideMixed_'.substr(hash('sha256', \ApplicationBenchmark\Graph::class), 0, 20);
        $cachedReady = ['branch' => (new ReflectionMethod($app, $branchMethod))->invoke($app) instanceof \ApplicationBenchmark\Branch,
            'root' => (new ReflectionMethod($app, $rootMethod))->invoke($app) instanceof \ApplicationBenchmark\Graph];
        if (!$cachedReady['branch'] || !$cachedReady['root']) { throw new RuntimeException('Recursive cached dependency graph did not activate.'); }
    }
    if ($stockHelpers) {
        $policy = (new ReflectionClass($app))->getStaticPropertyValue('__elideBuildCallbacks');
        if (($policy[$app::class] ?? null) !== true) { throw new RuntimeException('Constructor plans did not activate.'); }
        $constructorReady = true;
        if ($mode !== 'di-only') {
            $calls = (new ReflectionClass($app))->getStaticPropertyValue('__elideCallCallbacks');
            if (($calls[$app::class] ?? null) !== true) { throw new RuntimeException('Method plans did not activate.'); }
            $methodReady = true;
        }
    } else {
        foreach (['build', 'call'] as $method) {
            if ((new ReflectionMethod($app, $method))->getDeclaringClass()->getName() !== \Illuminate\Container\Container::class) { throw new RuntimeException('Ordinary helper mode must inherit native SDK '.$method.'.'); }
        }
        $constructorReady = false;
        $methodReady = false;
        if ($graphs) {
            if (class_exists('Elide\\Generated\\GraphDefinition', false)) { throw new RuntimeException('Ordinary helper mode unexpectedly activated generated graph factories.'); }
            $graphReady = false;
        }
    }
    if ($mode !== 'di-only' && ((\Elide\Generated\PipelinePlans::$accepted[\ApplicationBenchmark\Hop::class] ?? null) !== true || (\Elide\Generated\BusPlans::$accepted[\ApplicationBenchmark\Job::class] ?? null) !== true)) { throw new RuntimeException('Combined application plans did not activate.'); }
    $accepted = (new ReflectionClass(\Elide\Runtime\DefinitionPlan::class))->getStaticPropertyValue('accepted');
    foreach ($stockHelpers ? [\ApplicationBenchmark\Graph::class, \ApplicationBenchmark\Endpoint::class] : [\ApplicationBenchmark\Endpoint::class] as $class) {
        if (($accepted[$class] ?? null) !== true) { throw new RuntimeException('Application definition guard rejected a timed target: '.$class); }
    }
}

$owned = [];
foreach (get_declared_classes() as $loaded) {
    if (str_starts_with($loaded, 'Elide\\') && ! str_starts_with($loaded, 'Elide\\Generated\\')) {
        $file = (new ReflectionClass($loaded))->getFileName();
        if (! is_string($file) || ! str_starts_with(realpath($file), realpath($argv[7]).'/src/')) { throw new RuntimeException('Unfrozen SDK class: '.$loaded); }
        $owned[$loaded] = hash_file('sha256', $file);
    }
}
$callbackReady = ((new ReflectionMethod(\Illuminate\Container\Container::class, 'fireResolvingCallbacks'))->getStaticVariables()['__elideCallbackPolicies'][$app::class] ?? null) === true;
$pathsReady = count((new ReflectionMethod(\Illuminate\Validation\Validator::class, 'validated'))->getStaticVariables()['__elide_paths'] ?? []) === 5;
$methodCases = substr_count(file_get_contents(__DIR__.'/.elide-stock/CallsServices.php'), "case '");
if (! $callbackReady || ! $pathsReady || $methodCases !== 8) { throw new RuntimeException('Canonical stock readiness failed.'); }

$samples = [];
for ($measuredCycle = 0; $measuredCycle < $requests; $measuredCycle++) { $samples[] = $cycle(); }
$status = opcache_get_status(false);
$flags = array_combine(['opcache.enable_cli','opcache.file_update_protection','opcache.jit','opcache.jit_buffer_size'],array_map(ini_get(...),['opcache.enable_cli','opcache.file_update_protection','opcache.jit','opcache.jit_buffer_size']));
if ($flags !== ['opcache.enable_cli'=>'1','opcache.file_update_protection'=>'0','opcache.jit'=>'tracing','opcache.jit_buffer_size'=>'64M'] || !($status['opcache_enabled']??false) || !($status['jit']['on']??false)) { throw new RuntimeException('Runtime flags mismatch'); }
$rss=getrusage()['ru_maxrss'];
echo json_encode(['exploratory_only'=>true,'formal_http_claim'=>false,'requests'=>$requests,'warmup_cycles'=>1024,'correctness'=>true,'readiness'=>['constructors'=>$constructorReady,'methods'=>$methodReady,'graphs'=>$graphReady,'callback'=>$callbackReady,'validation_paths5'=>$pathsReady,'eight_method_cases'=>$methodCases===8],'total_ns'=>array_sum($samples),'samples_ns'=>$samples,'response_hash'=>hash_final($hash),'setup_ms'=>$setup/1e6,'activation_ms'=>$activation/1e6,'cold_request_ms'=>$cold/1e6,'startup_ms'=>($setup+$cold)/1e6,'php_peak_mib'=>memory_get_peak_usage(true)/1048576,'rss_peak_mib'=>PHP_OS_FAMILY==='Darwin'?$rss/1048576:$rss/1024,'opcache_mib'=>($status['memory_usage']['used_memory']??0)/1048576,'php'=>PHP_VERSION,'laravel'=>\Composer\InstalledVersions::getPrettyVersion('laravel/framework'),'flags'=>$flags,'owned_sdk_files'=>$owned],JSON_THROW_ON_ERROR);
