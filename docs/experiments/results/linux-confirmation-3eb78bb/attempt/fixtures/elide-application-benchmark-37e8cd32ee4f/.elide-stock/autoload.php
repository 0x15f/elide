<?php

// Cold files use overlays; already-loaded original files retain native source. Runtime services remain dynamic.
(static function (): void {
\Elide\Runtime\Artifact::activate(__DIR__, autoloadFramework: false);
$map = array (
  'ApplicationBenchmark\\Branch' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Endpoint' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Graph' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Hop' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Input' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Job' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Leaf' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Listener' => 'source/app/Workload.php',
  'ApplicationBenchmark\\NestedGraph' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Payload' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Port' => 'source/app/Workload.php',
  'ApplicationBenchmark\\Scope' => 'source/app/Workload.php',
);
$origins = array (
  'source/app/Workload.php' => 'app/Workload.php',
);
$native = [];
foreach ($map as $class => $file) {
    if (class_exists($class, false) || interface_exists($class, false) || trait_exists($class, false)) {
        if ((new \ReflectionClass($class))->getFileName() !== \realpath(\Elide\Generated\PROJECT_ROOT.'/'.$origins[$file])) {
            throw new \RuntimeException('Loaded application declaration does not match original source ownership.');
        }
        $native[$file] = true;
    }
}
foreach ($map as $class => $file) { if (isset($native[$file])) { unset($map[$class]); } }
\Elide\Runtime\DefinitionPlan::sources($origins, __DIR__, \Elide\Generated\PROJECT_ROOT, $native);
\Elide\Runtime\DefinitionPlan::compilerTraits(array (
), __DIR__);
\Elide\Runtime\FrameworkOverlay::install(array (
  'Illuminate\\Pipeline\\Pipeline' => 
  array (
    'file' => 'framework/Pipeline.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Pipeline/Pipeline.php',
    ),
  ),
  'Illuminate\\Support\\Arr' => 
  array (
    'file' => 'framework/Arr.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php',
    ),
    'allow_loaded' => true,
    'builtins' => 
    array (
      0 => 'is_array',
      1 => 'is_null',
      2 => 'is_float',
      3 => 'is_int',
      4 => 'is_string',
      5 => 'array_key_exists',
    ),
  ),
  'Illuminate\\Support\\Str' => 
  array (
    'file' => 'framework/Str.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Str.php',
    ),
    'allow_loaded' => true,
    'builtins' => 
    array (
      0 => 'is_null',
      1 => 'is_string',
      2 => 'is_iterable',
      3 => 'str_contains',
      4 => 'str_starts_with',
    ),
  ),
  'Illuminate\\Routing\\Router' => 
  array (
    'file' => 'framework/Router.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Router.php',
    ),
  ),
  'Illuminate\\Foundation\\Http\\Kernel' => 
  array (
    'file' => 'framework/HttpKernel.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Kernel.php',
    ),
    'allow_loaded' => true,
  ),
  'Illuminate\\Support\\Defer\\DeferredCallbackCollection' => 
  array (
    'file' => 'framework/DeferredCallbackCollection.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Defer/DeferredCallbackCollection.php',
    ),
    'allow_loaded' => true,
  ),
  'Illuminate\\Foundation\\Http\\Middleware\\TransformsRequest' => 
  array (
    'file' => 'framework/TransformsRequest.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/TransformsRequest.php',
    ),
    'allow_loaded' => true,
    'builtins' => 
    array (
      0 => 'strlen',
    ),
  ),
  'Illuminate\\Foundation\\Http\\Middleware\\TrimStrings' => 
  array (
    'file' => 'framework/TrimStrings.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/TrimStrings.php',
    ),
    'allow_loaded' => true,
  ),
  'Illuminate\\Http\\Middleware\\HandleCors' => 
  array (
    'file' => 'framework/HandleCors.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Middleware/HandleCors.php',
    ),
    'allow_loaded' => true,
  ),
  'Illuminate\\Container\\Container' => 
  array (
    'file' => 'framework/Container.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Container/Container.php',
    ),
    'allow_loaded' => true,
    'builtins' => 
    array (
      0 => 'is_null',
      1 => 'class_exists',
    ),
  ),
  'Illuminate\\Events\\Dispatcher' => 
  array (
    'file' => 'framework/Dispatcher.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php',
    ),
  ),
  'Illuminate\\Bus\\Dispatcher' => 
  array (
    'file' => 'framework/BusDispatcher.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Bus/Dispatcher.php',
    ),
  ),
  'Illuminate\\Validation\\Validator' => 
  array (
    'file' => 'framework/Validator.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/Validator.php',
    ),
  ),
  'Illuminate\\Foundation\\Http\\FormRequest' => 
  array (
    'file' => 'framework/FormRequest.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/FormRequest.php',
    ),
  ),
  'Illuminate\\Validation\\ValidationRuleParser' => 
  array (
    'file' => 'framework/ValidationRuleParser.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidationRuleParser.php',
    ),
  ),
  'Illuminate\\Routing\\ControllerDispatcher' => 
  array (
    'file' => 'framework/ControllerDispatcher.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/ControllerDispatcher.php',
    ),
  ),
  'Illuminate\\Routing\\Controller' => 
  array (
    'file' => 'framework/Controller.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Controller.php',
    ),
  ),
  'Illuminate\\Routing\\RouteSignatureParameters' => 
  array (
    'file' => 'framework/RouteSignatureParameters.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/RouteSignatureParameters.php',
    ),
  ),
  'Illuminate\\Routing\\Route' => 
  array (
    'file' => 'framework/Route.php',
    'original' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Route.php',
    ),
    'allow_loaded' => true,
  ),
), __DIR__);
require_once __DIR__.'/PipelinePlans.php';
require_once __DIR__.'/BusPlans.php';
require_once __DIR__.'/Facades.php';
require_once __DIR__.'/EloquentDispatch.php';
require_once __DIR__.'/MacroDispatch.php';
require_once __DIR__.'/BuildsServices.php';
require_once __DIR__.'/GraphFactories.php';
require_once __DIR__.'/CallsServices.php';
if (! \Elide\Runtime\DefinitionPlan::accepts(\Illuminate\Routing\ControllerDispatcher::class, array (
  'Illuminate\\Routing\\Contracts\\ControllerDispatcher' => 
  array (
    'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Contracts/ControllerDispatcher.php',
    'parent' => NULL,
    'traits' => 
    array (
    ),
    'interfaces' => 
    array (
    ),
    'instantiable' => false,
  ),
  'Illuminate\\Routing\\ControllerDispatcher' => 
  array (
    'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/ControllerDispatcher.php',
    'parent' => NULL,
    'traits' => 
    array (
      0 => 'Illuminate\\Routing\\FiltersControllerMiddleware',
      1 => 'Illuminate\\Routing\\ResolvesRouteDependencies',
    ),
    'interfaces' => 
    array (
      0 => 'Illuminate\\Routing\\Contracts\\ControllerDispatcher',
    ),
    'instantiable' => true,
  ),
  'Illuminate\\Routing\\FiltersControllerMiddleware' => 
  array (
    'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/FiltersControllerMiddleware.php',
    'parent' => NULL,
    'traits' => 
    array (
    ),
    'interfaces' => 
    array (
    ),
    'instantiable' => false,
  ),
  'Illuminate\\Routing\\ResolvesRouteDependencies' => 
  array (
    'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/ResolvesRouteDependencies.php',
    'parent' => NULL,
    'traits' => 
    array (
    ),
    'interfaces' => 
    array (
    ),
    'instantiable' => false,
  ),
))) {
    throw new \RuntimeException('Generated controller dispatcher requires its compiled framework definition.');
}
require_once __DIR__.'/ControllerDispatcher.php';
$plans = array (
);
spl_autoload_register(static function (string $class) use ($map, $plans): void {
    if (isset($map[$class])) { \Elide\Runtime\DefinitionPlan::load($map[$class], $plans[$map[$class]] ?? [], __DIR__); }
    elseif ($class === 'Elide\Generated\Container') { require_once __DIR__.'/Container.php'; }
    elseif ($class === 'Elide\Generated\Application') { require_once __DIR__.'/Application.php'; }
}, true, true);
})();
