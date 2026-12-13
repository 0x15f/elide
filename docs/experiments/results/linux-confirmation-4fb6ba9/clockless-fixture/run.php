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
$formalSnapshot = static function (string $directory): array {
    if (!is_dir($directory)) { throw new RuntimeException('Actual artifact directory is missing.'); }
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $entry) {
        if ($entry->isLink()) { throw new RuntimeException('Actual artifact symlink is unsupported.'); }
        if ($entry->isFile()) { $files[substr($entry->getPathname(), strlen($directory) + 1)] = hash_file('sha256', $entry->getPathname()); }
    }
    ksort($files);
    if ($files === []) { throw new RuntimeException('Actual artifact is empty.'); }
    return $files;
};
$formalProof = ['worker_pid' => getmypid(), 'os_family' => PHP_OS_FAMILY, 'architecture' => php_uname('m'), 'callback_ready' => null, 'validation_paths5_ready' => null, 'method_case_count' => null, 'frozen_elide_owners' => []];
if (PHP_VERSION !== '8.5.13' || PHP_OS_FAMILY !== 'Linux' || php_uname('m') !== 'x86_64' || PHP_ZTS) { throw new RuntimeException('Formal Linux runtime mismatch.'); }
if (hash_file('sha256', __DIR__.'/app/Workload.php') !== '337ee63a3c10456de4e65dfc8856155f2bd8c617296c2073a62227131d99d366') { throw new RuntimeException('Actual exported workload changed.'); }
foreach (get_declared_classes() as $formalClass) {
    if (str_starts_with($formalClass, 'Elide\\') && !str_starts_with($formalClass, 'Elide\\Generated\\')) {
        $formalFile = (new ReflectionClass($formalClass))->getFileName();
        if (!is_string($formalFile) || !str_starts_with(realpath($formalFile), "/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/0x15f/elide".'/src/')) { throw new RuntimeException('Unfrozen Elide source: '.$formalClass); }
        $formalProof['frozen_elide_owners'][$formalClass] = hash_file('sha256', $formalFile);
    }
}
$formalFlags = array_combine(['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'], array_map(ini_get(...), ['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size']));
$formalStatus = opcache_get_status(false);
if ($formalFlags !== ['opcache.enable_cli'=>'1','opcache.file_update_protection'=>'0','opcache.jit'=>'tracing','opcache.jit_buffer_size'=>'64M'] || !($formalStatus['opcache_enabled'] ?? false) || !($formalStatus['jit']['on'] ?? false)) { throw new RuntimeException('Runtime flags/OPcache/JIT mismatch.'); }
if ($mode !== 'native') {
    $formalProof['callback_ready'] = ((new ReflectionMethod(\Illuminate\Container\Container::class, 'fireResolvingCallbacks'))->getStaticVariables()['__elideCallbackPolicies'][$app::class] ?? null) === true;
    $formalProof['validation_paths5_ready'] = count((new ReflectionMethod(\Illuminate\Validation\Validator::class, 'validated'))->getStaticVariables()['__elide_paths'] ?? []) === 5;
    $formalProof['method_case_count'] = substr_count(file_get_contents(__DIR__.'/.elide-'.$mode.'/CallsServices.php'), "case '");
    if (!$constructorReady || !$methodReady || !$graphReady || !$formalProof['callback_ready'] || !$formalProof['validation_paths5_ready'] || $formalProof['method_case_count'] !== 8) { throw new RuntimeException('Formal startup readiness failed.'); }
    if ((new ReflectionClass(\Illuminate\Container\Container::class))->getFileName() !== __DIR__.'/.elide-'.$mode.'/framework/Container.php') { throw new RuntimeException('Container owned SDK inactive.'); }
}
$formalProof['fixture_root'] = __DIR__;
$formalProof['timed_artifacts_before'] = $mode === 'native' ? [] : $formalSnapshot(__DIR__.'/.elide-'.$mode);
$samples = [];
for ($i = 0; $i < $requests; $i++) { $samples[] = $cycle(); }
$di = [];
$rootBuilds = 0;
$rootBuildCallbacks = null;
$cachedPort = $cached ? $app->make(\ApplicationBenchmark\Port::class) : null;
foreach (['transient', 'nested', 'root-build', 'singleton'] as $kind) {
    if ($kind === 'root-build') {
        $app->singleton(\ApplicationBenchmark\Graph::class);
        $app->afterResolving(\ApplicationBenchmark\Graph::class, static function () use (&$rootBuilds) { $rootBuilds++; });
        if ($mode === 'pure' && !$cached && ! (new ReflectionMethod($app, $pureMethod))->invoke($app) instanceof \ApplicationBenchmark\Graph) {
            throw new RuntimeException('Root policy graph did not activate.');
        }
    }
    if ($kind === 'singleton') { $app->singleton(\ApplicationBenchmark\Graph::class); $shared = $app->make(\ApplicationBenchmark\Graph::class); }
    $iterations = $smoke ? 3 : 5000;
    for ($round = 0; $round < ($smoke ? 1 : 9); $round++) {
        $before = hrtime(true);
        for ($i = 0; $i < $iterations; $i++) { if ($kind === 'root-build') { $app->forgetInstance(\ApplicationBenchmark\Graph::class); } $graph = $app->make($kind === 'nested' ? \ApplicationBenchmark\NestedGraph::class : \ApplicationBenchmark\Graph::class); }
        $di[$kind][] = (hrtime(true) - $before) / $iterations;
        if (($kind === 'nested' ? $graph->observed : $graph->value()) !== 4 || ($kind === 'singleton' && $graph !== $shared)) { throw new RuntimeException('Application DI value or singleton identity changed.'); }
        $actual = $kind === 'nested' ? $graph->graph : $graph;
        if ($cached && ($actual->leaf !== $cachedPort || $actual->branch->leaf !== $cachedPort)) { throw new RuntimeException('Cached dependency identity changed across the nested graph.'); }
        unset($actual);
    }
    if ($kind === 'root-build') {
        $rootBuildCallbacks = $rootBuilds;
        if ($rootBuilds !== ($smoke ? 1 : 9) * $iterations) { throw new RuntimeException('Root callbacks did not run once per construction.'); }
    }
    sort($di[$kind]);
}
sort($samples); $count = count($samples);
$status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
$usage = function_exists('getrusage') ? getrusage() : [];
$rss = isset($usage['ru_maxrss']) ? $usage['ru_maxrss'] / (PHP_OS_FAMILY === 'Darwin' ? 1048576 : 1024) : null;
 $formalProof['timed_artifacts_after'] = $mode === 'native' ? [] : $formalSnapshot(__DIR__.'/.elide-'.$mode);
if ($formalProof['timed_artifacts_after'] !== $formalProof['timed_artifacts_before']) { throw new RuntimeException('Actual kernel artifact changed.'); }
echo json_encode(['formal_startup' => $formalProof, 'mode' => $mode, 'constructor_ready' => $constructorReady, 'method_ready' => $methodReady, 'graph_ready' => $graphReady, 'validation_success_ready' => $validationReady, 'validation_results_ready' => $validationResultsReady, 'cached_graph_ready' => $cachedReady, 'pure_graph_ready' => $pureReady, 'pure_callback_boundaries' => $pureCallbacks, 'di_transient_ns' => $di['transient'][intdiv(count($di['transient']), 2)], 'di_nested_ns' => $di['nested'][intdiv(count($di['nested']), 2)], 'di_root_build_ns' => $di['root-build'][intdiv(count($di['root-build']), 2)], 'root_build_callbacks' => $rootBuildCallbacks, 'di_singleton_ns' => $di['singleton'][intdiv(count($di['singleton']), 2)], 'php' => PHP_VERSION, 'laravel' => \Composer\InstalledVersions::getPrettyVersion('laravel/framework'), 'runtime_flags' => array_combine(['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'], array_map(ini_get(...), ['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'])), 'opcache' => $status['opcache_enabled'] ?? false, 'jit' => $status['jit']['on'] ?? false, 'requests' => $count, 'throughput' => $count * 1e9 / array_sum($samples), 'p50_us' => $samples[(int) floor(($count - 1) * 0.50)] / 1000, 'p95_us' => $samples[(int) floor(($count - 1) * 0.95)] / 1000, 'p99_us' => $samples[(int) floor(($count - 1) * 0.99)] / 1000, 'setup_ms' => $setup / 1e6, 'activation_ms' => $activation / 1e6, 'cold_request_ms' => $cold / 1e6, 'cold_start_ms' => ($setup + $cold) / 1e6, 'php_peak_mib' => memory_get_peak_usage(true) / 1048576, 'rss_peak_mib' => $rss, 'opcache_mib' => ($status['memory_usage']['used_memory'] ?? 0) / 1048576, 'response_hash' => hash_final($hash)], JSON_THROW_ON_ERROR);