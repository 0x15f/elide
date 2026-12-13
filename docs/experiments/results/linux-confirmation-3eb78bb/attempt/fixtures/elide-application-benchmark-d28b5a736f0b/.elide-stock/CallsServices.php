<?php

namespace Elide\Generated;

use function array_key_exists, array_merge, array_pop, array_values, count, is_array, is_object, is_string;

final class MethodDefinitions
{
    public const TYPES = array (
  'ApplicationBenchmark\\Endpoint' => 
  array (
    'ApplicationBenchmark\\Endpoint' => 
    array (
      'project' => 'app/Workload.php',
      'parent' => 'Illuminate\\Routing\\Controller',
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => true,
    ),
    'Illuminate\\Routing\\Controller' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Controller.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
  ),
  'ApplicationBenchmark\\Graph' => 
  array (
    'ApplicationBenchmark\\Graph' => 
    array (
      'project' => 'app/Workload.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => true,
    ),
  ),
  'ApplicationBenchmark\\Hop' => 
  array (
    'ApplicationBenchmark\\Hop' => 
    array (
      'project' => 'app/Workload.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => true,
    ),
  ),
  'ApplicationBenchmark\\Input' => 
  array (
    'ApplicationBenchmark\\Input' => 
    array (
      'project' => 'app/Workload.php',
      'parent' => 'Illuminate\\Foundation\\Http\\FormRequest',
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
        0 => 'ArrayAccess',
        1 => 'Illuminate\\Contracts\\Support\\Arrayable',
        2 => 'Illuminate\\Contracts\\Validation\\ValidatesWhenResolved',
        3 => 'Stringable',
      ),
      'instantiable' => true,
    ),
    'ArrayAccess' => 
    array (
      'internal' => true,
      'interface' => true,
      'trait' => false,
      'enum' => false,
      'instantiable' => false,
      'parent' => NULL,
      'interfaces' => 
      array (
      ),
    ),
    'Illuminate\\Contracts\\Support\\Arrayable' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Contracts\\Validation\\ValidatesWhenResolved' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Validation/ValidatesWhenResolved.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Foundation\\Http\\Concerns\\InteractsWithModels' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Concerns/InteractsWithModels.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Foundation\\Http\\FormRequest' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/FormRequest.php',
      'parent' => 'Illuminate\\Http\\Request',
      'traits' => 
      array (
        0 => 'Illuminate\\Foundation\\Http\\Concerns\\InteractsWithModels',
        1 => 'Illuminate\\Validation\\ValidatesWhenResolvedTrait',
      ),
      'interfaces' => 
      array (
        0 => 'ArrayAccess',
        1 => 'Illuminate\\Contracts\\Support\\Arrayable',
        2 => 'Illuminate\\Contracts\\Validation\\ValidatesWhenResolved',
        3 => 'Stringable',
      ),
      'instantiable' => true,
    ),
    'Illuminate\\Http\\Concerns\\CanBePrecognitive' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/CanBePrecognitive.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Http\\Concerns\\InteractsWithContentTypes' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithContentTypes.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Http\\Concerns\\InteractsWithFlashData' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithFlashData.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Http\\Concerns\\InteractsWithInput' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithInput.php',
      'parent' => NULL,
      'traits' => 
      array (
        0 => 'Illuminate\\Support\\Traits\\Dumpable',
        1 => 'Illuminate\\Support\\Traits\\InteractsWithData',
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Http\\Request' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Request.php',
      'parent' => 'Symfony\\Component\\HttpFoundation\\Request',
      'traits' => 
      array (
        0 => 'Illuminate\\Http\\Concerns\\CanBePrecognitive',
        1 => 'Illuminate\\Http\\Concerns\\InteractsWithContentTypes',
        2 => 'Illuminate\\Http\\Concerns\\InteractsWithFlashData',
        3 => 'Illuminate\\Http\\Concerns\\InteractsWithInput',
        4 => 'Illuminate\\Support\\Traits\\Conditionable',
        5 => 'Illuminate\\Support\\Traits\\Macroable',
      ),
      'interfaces' => 
      array (
        0 => 'ArrayAccess',
        1 => 'Illuminate\\Contracts\\Support\\Arrayable',
        2 => 'Stringable',
      ),
      'instantiable' => true,
    ),
    'Illuminate\\Support\\Traits\\Conditionable' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Support\\Traits\\Dumpable' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/Dumpable.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Support\\Traits\\InteractsWithData' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/InteractsWithData.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Support\\Traits\\Macroable' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Illuminate\\Validation\\ValidatesWhenResolvedTrait' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidatesWhenResolvedTrait.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
    'Stringable' => 
    array (
      'internal' => true,
      'interface' => true,
      'trait' => false,
      'enum' => false,
      'instantiable' => false,
      'parent' => NULL,
      'interfaces' => 
      array (
      ),
    ),
    'Symfony\\Component\\HttpFoundation\\Request' => 
    array (
      'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/symfony/http-foundation/Request.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
        0 => 'Stringable',
      ),
      'instantiable' => true,
    ),
  ),
  'ApplicationBenchmark\\Job' => 
  array (
    'ApplicationBenchmark\\Job' => 
    array (
      'project' => 'app/Workload.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => true,
    ),
  ),
  'ApplicationBenchmark\\Leaf' => 
  array (
    'ApplicationBenchmark\\Leaf' => 
    array (
      'project' => 'app/Workload.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
        0 => 'ApplicationBenchmark\\Port',
      ),
      'instantiable' => true,
    ),
    'ApplicationBenchmark\\Port' => 
    array (
      'project' => 'app/Workload.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => false,
    ),
  ),
  'ApplicationBenchmark\\Listener' => 
  array (
    'ApplicationBenchmark\\Listener' => 
    array (
      'project' => 'app/Workload.php',
      'parent' => NULL,
      'traits' => 
      array (
      ),
      'interfaces' => 
      array (
      ),
      'instantiable' => true,
    ),
  ),
);
    public const CALLBACKS = array (
  'owner' => 'Illuminate\\Container\\Container',
  'file' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Container/Container.php',
  'guards' => 
  array (
    0 => 'getClassForCallable',
    1 => 'hasMethodBinding',
    2 => 'callMethodBinding',
  ),
);
}

trait CallsServices
{
    private static array $__elideCallCallbacks = [];
    private static array $__elideCallDefinitions = [];
    public function call($callback, array $parameters = [], $defaultMethod = null)
    {
        if (! (self::$__elideCallCallbacks[$this::class] ??= \Elide\Runtime\AttributeCallbacks::stock($this, MethodDefinitions::CALLBACKS) && \Elide\Runtime\FrameworkOverlay::stockBuiltins(\Illuminate\Container\BoundMethod::class, ['array_merge', 'array_values', 'array_pop']))) { return parent::call($callback, $parameters, $defaultMethod); }
        $elideOriginalCallback = $callback; $elideMode = 0;
        // Modes: original/array=0, resolved factory=1, invokable object=2, static string=3.
        if (! is_array($callback)) {
            if (is_object($callback) && $defaultMethod === null && ! $callback instanceof \Closure) {
                $callback = [$callback, '__invoke']; $elideMode = 2;
            } elseif (is_string($callback) && ! str_contains($callback, '::')
                && (substr_count($callback, '@') === 1 || ($defaultMethod && ! str_contains($callback, '@'))
                    || (! $defaultMethod && isset(MethodDefinitions::TYPES[$callback]) && class_exists($callback, false) && method_exists($callback, '__invoke')))) {
                $elideDefault = $defaultMethod;
                if (! $elideDefault && method_exists($callback, '__invoke')) { $elideDefault = '__invoke'; }
                $elideSegments = explode('@', $callback);
                $elideMethod = count($elideSegments) === 2 ? $elideSegments[1] : $elideDefault;
                $callback = [$this->make($elideSegments[0]), $elideMethod];
                $elideMode = 1; $defaultMethod = null;
            }
            if (is_string($callback) && substr_count($callback, '::') === 1) {
                $callback = explode('::', $callback); $elideMode = 3;
            }
        }
        if (! is_array($callback) || count($callback) !== 2 || ! isset($callback[0], $callback[1])
            || (! is_object($callback[0]) && ! is_string($callback[0])) || ! is_string($callback[1]) || $defaultMethod !== null) {
            return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1);
        }
        $elideClass = is_object($callback[0]) ? $callback[0]::class : $callback[0];
        if ($elideMode < 2 && $this->hasMethodBinding($elideClass.'@'.$callback[1])) {
            return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1);
        }
        switch ($elideClass.'::'.$callback[1]) {
            case 'ApplicationBenchmark\\Endpoint::__invoke':
                if (! is_object($callback[0])) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                if (! (self::$__elideCallDefinitions[$elideClass] ??= \Elide\Runtime\DefinitionPlan::accepts($elideClass, \Elide\Generated\MethodDefinitions::TYPES[$elideClass]))) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                $class = \ApplicationBenchmark\Endpoint::class;
                $pushed = $elideMode !== 1 && ! in_array($class, $this->buildStack, true);
                if ($pushed) { $this->buildStack[] = $class; }
                try {
                    $remaining = $parameters; $arguments = [];
                    if (array_key_exists('request', $remaining)) {
                        $arguments[] = $remaining['request']; unset($remaining['request']);
                    } elseif (array_key_exists(\ApplicationBenchmark\Input::class, $remaining)) {
                        $arguments[] = $remaining[\ApplicationBenchmark\Input::class]; unset($remaining[\ApplicationBenchmark\Input::class]);
                    } else { $arguments[] = $this->make(\ApplicationBenchmark\Input::class); }
                    if (array_key_exists('graph', $remaining)) {
                        $arguments[] = $remaining['graph']; unset($remaining['graph']);
                    } elseif (array_key_exists(\ApplicationBenchmark\Graph::class, $remaining)) {
                        $arguments[] = $remaining[\ApplicationBenchmark\Graph::class]; unset($remaining[\ApplicationBenchmark\Graph::class]);
                    } else { $arguments[] = $this->make(\ApplicationBenchmark\Graph::class); }
                    if (array_key_exists('scope', $remaining)) {
                        $arguments[] = $remaining['scope']; unset($remaining['scope']);
                    } elseif (array_key_exists(\ApplicationBenchmark\Scope::class, $remaining)) {
                        $arguments[] = $remaining[\ApplicationBenchmark\Scope::class]; unset($remaining[\ApplicationBenchmark\Scope::class]);
                    } else { $arguments[] = $this->make(\ApplicationBenchmark\Scope::class); }
                    if (array_key_exists('bus', $remaining)) {
                        $arguments[] = $remaining['bus']; unset($remaining['bus']);
                    } elseif (array_key_exists(\Illuminate\Contracts\Bus\Dispatcher::class, $remaining)) {
                        $arguments[] = $remaining[\Illuminate\Contracts\Bus\Dispatcher::class]; unset($remaining[\Illuminate\Contracts\Bus\Dispatcher::class]);
                    } else { $arguments[] = $this->make(\Illuminate\Contracts\Bus\Dispatcher::class); }
                    if (array_key_exists('events', $remaining)) {
                        $arguments[] = $remaining['events']; unset($remaining['events']);
                    } elseif (array_key_exists(\Illuminate\Contracts\Events\Dispatcher::class, $remaining)) {
                        $arguments[] = $remaining[\Illuminate\Contracts\Events\Dispatcher::class]; unset($remaining[\Illuminate\Contracts\Events\Dispatcher::class]);
                    } else { $arguments[] = $this->make(\Illuminate\Contracts\Events\Dispatcher::class); }
                    return $callback[0]->__invoke(...($remaining === [] ? $arguments : array_values(array_merge($arguments, array_values($remaining)))));
                }
                finally { if ($pushed) { array_pop($this->buildStack); } }
            case 'ApplicationBenchmark\\Graph::value':
                if (! is_object($callback[0])) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                if (! (self::$__elideCallDefinitions[$elideClass] ??= \Elide\Runtime\DefinitionPlan::accepts($elideClass, \Elide\Generated\MethodDefinitions::TYPES[$elideClass]))) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                $class = \ApplicationBenchmark\Graph::class;
                $pushed = $elideMode !== 1 && ! in_array($class, $this->buildStack, true);
                if ($pushed) { $this->buildStack[] = $class; }
                try {
                    $remaining = $parameters; $arguments = [];

                    return $callback[0]->value(...($remaining === [] ? $arguments : array_values(array_merge($arguments, array_values($remaining)))));
                }
                finally { if ($pushed) { array_pop($this->buildStack); } }
            case 'ApplicationBenchmark\\Hop::handle':
                if (! is_object($callback[0])) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                if (! (self::$__elideCallDefinitions[$elideClass] ??= \Elide\Runtime\DefinitionPlan::accepts($elideClass, \Elide\Generated\MethodDefinitions::TYPES[$elideClass]))) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                $class = \ApplicationBenchmark\Hop::class;
                $pushed = $elideMode !== 1 && ! in_array($class, $this->buildStack, true);
                if ($pushed) { $this->buildStack[] = $class; }
                try {
                    $remaining = $parameters; $arguments = [];
                    if (array_key_exists('request', $remaining)) {
                        $arguments[] = $remaining['request']; unset($remaining['request']);
                    } else { $arguments[] = throw new \Illuminate\Contracts\Container\BindingResolutionException('Unable to resolve dependency [Parameter #0 [ <required> $request ]] in class ApplicationBenchmark\\Hop'); }
                    if (array_key_exists('next', $remaining)) {
                        $arguments[] = $remaining['next']; unset($remaining['next']);
                    } else { $arguments[] = throw new \Illuminate\Contracts\Container\BindingResolutionException('Unable to resolve dependency [Parameter #1 [ <required> $next ]] in class ApplicationBenchmark\\Hop'); }
                    if (array_key_exists('increment', $remaining)) {
                        $arguments[] = $remaining['increment']; unset($remaining['increment']);
                    } else { $arguments[] = ('1'); }
                    return $callback[0]->handle(...($remaining === [] ? $arguments : array_values(array_merge($arguments, array_values($remaining)))));
                }
                finally { if ($pushed) { array_pop($this->buildStack); } }
            case 'ApplicationBenchmark\\Input::authorize':
                if (! is_object($callback[0])) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                if (! (self::$__elideCallDefinitions[$elideClass] ??= \Elide\Runtime\DefinitionPlan::accepts($elideClass, \Elide\Generated\MethodDefinitions::TYPES[$elideClass]))) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                $class = \ApplicationBenchmark\Input::class;
                $pushed = $elideMode !== 1 && ! in_array($class, $this->buildStack, true);
                if ($pushed) { $this->buildStack[] = $class; }
                try {
                    $remaining = $parameters; $arguments = [];

                    return $callback[0]->authorize(...($remaining === [] ? $arguments : array_values(array_merge($arguments, array_values($remaining)))));
                }
                finally { if ($pushed) { array_pop($this->buildStack); } }
            case 'ApplicationBenchmark\\Input::rules':
                if (! is_object($callback[0])) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                if (! (self::$__elideCallDefinitions[$elideClass] ??= \Elide\Runtime\DefinitionPlan::accepts($elideClass, \Elide\Generated\MethodDefinitions::TYPES[$elideClass]))) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                $class = \ApplicationBenchmark\Input::class;
                $pushed = $elideMode !== 1 && ! in_array($class, $this->buildStack, true);
                if ($pushed) { $this->buildStack[] = $class; }
                try {
                    $remaining = $parameters; $arguments = [];

                    return $callback[0]->rules(...($remaining === [] ? $arguments : array_values(array_merge($arguments, array_values($remaining)))));
                }
                finally { if ($pushed) { array_pop($this->buildStack); } }
            case 'ApplicationBenchmark\\Job::handle':
                if (! is_object($callback[0])) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                if (! (self::$__elideCallDefinitions[$elideClass] ??= \Elide\Runtime\DefinitionPlan::accepts($elideClass, \Elide\Generated\MethodDefinitions::TYPES[$elideClass]))) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                $class = \ApplicationBenchmark\Job::class;
                $pushed = $elideMode !== 1 && ! in_array($class, $this->buildStack, true);
                if ($pushed) { $this->buildStack[] = $class; }
                try {
                    $remaining = $parameters; $arguments = [];
                    if (array_key_exists('leaf', $remaining)) {
                        $arguments[] = $remaining['leaf']; unset($remaining['leaf']);
                    } elseif (array_key_exists(\ApplicationBenchmark\Port::class, $remaining)) {
                        $arguments[] = $remaining[\ApplicationBenchmark\Port::class]; unset($remaining[\ApplicationBenchmark\Port::class]);
                    } else { $arguments[] = $this->make(\ApplicationBenchmark\Port::class); }
                    return $callback[0]->handle(...($remaining === [] ? $arguments : array_values(array_merge($arguments, array_values($remaining)))));
                }
                finally { if ($pushed) { array_pop($this->buildStack); } }
            case 'ApplicationBenchmark\\Leaf::value':
                if (! is_object($callback[0])) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                if (! (self::$__elideCallDefinitions[$elideClass] ??= \Elide\Runtime\DefinitionPlan::accepts($elideClass, \Elide\Generated\MethodDefinitions::TYPES[$elideClass]))) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                $class = \ApplicationBenchmark\Leaf::class;
                $pushed = $elideMode !== 1 && ! in_array($class, $this->buildStack, true);
                if ($pushed) { $this->buildStack[] = $class; }
                try {
                    $remaining = $parameters; $arguments = [];

                    return $callback[0]->value(...($remaining === [] ? $arguments : array_values(array_merge($arguments, array_values($remaining)))));
                }
                finally { if ($pushed) { array_pop($this->buildStack); } }
            case 'ApplicationBenchmark\\Listener::handle':
                if (! is_object($callback[0])) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                if (! (self::$__elideCallDefinitions[$elideClass] ??= \Elide\Runtime\DefinitionPlan::accepts($elideClass, \Elide\Generated\MethodDefinitions::TYPES[$elideClass]))) { return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1); }
                $class = \ApplicationBenchmark\Listener::class;
                $pushed = $elideMode !== 1 && ! in_array($class, $this->buildStack, true);
                if ($pushed) { $this->buildStack[] = $class; }
                try {
                    $remaining = $parameters; $arguments = [];
                    if (array_key_exists('payload', $remaining)) {
                        $arguments[] = $remaining['payload']; unset($remaining['payload']);
                    } elseif (array_key_exists(\ApplicationBenchmark\Payload::class, $remaining)) {
                        $arguments[] = $remaining[\ApplicationBenchmark\Payload::class]; unset($remaining[\ApplicationBenchmark\Payload::class]);
                    } else { $arguments[] = $this->make(\ApplicationBenchmark\Payload::class); }
                    return $callback[0]->handle(...($remaining === [] ? $arguments : array_values(array_merge($arguments, array_values($remaining)))));
                }
                finally { if ($pushed) { array_pop($this->buildStack); } }
        }
        return $this->__elideCallFallback($elideOriginalCallback, $callback, $parameters, $defaultMethod, $elideMode === 1);
    }
    private function __elideCallFallback($original, $callback, array $parameters, $defaultMethod, bool $factory)
    {
        return $factory ? \Illuminate\Container\BoundMethod::call($this, $callback, $parameters)
            : parent::call($original, $parameters, $defaultMethod);
    }
}
