<?php

namespace Elide\Generated;

final class BuildCallbackPolicy
{
    public const POLICY = array('owner' => 'Illuminate\Container\Container', 'file' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Container/Container.php', 'guards' => array(0 => 'resolveDependencies', 1 => 'resolveClass', 2 => 'resolvePrimitive', 3 => 'unresolvablePrimitive', 4 => 'resolveVariadicClass', 5 => 'hasParameterOverride', 6 => 'getParameterOverride', 7 => 'getLastParameterOverride', 8 => 'getAlias', 9 => 'isAlias', 10 => 'getContextualConcrete', 11 => 'findInContextualBindings'), 'storage' => array(0 => 'with'));
    public const BUILD = array('owner' => 'Illuminate\Container\Container', 'file' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Container/Container.php', 'start' => 1129, 'end' => 1195);
}
trait BuildsServices
{
    private static array $__elideBuildCallbacks = [];
    private static array $__elideBuildDefinitions = [];
    public function build($concrete)
    {
        if (!is_string($concrete)) {
            return parent::build($concrete);
        }
        if (!self::$__elideBuildCallbacks[$this::class] ??= \Elide\Runtime\AttributeCallbacks::stock($this, BuildCallbackPolicy::POLICY)) {
            return parent::build($concrete);
        }
        if (!\is_array($this->with) || ($this->with === [] ? [] : $this->with[\array_key_last($this->with)]) !== []) {
            return parent::build($concrete);
        }
        switch ($concrete) {
            case \ApplicationBenchmark\Branch::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Branch' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_9fe9bda1b6c25c3622fa($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Branch(...$arguments);
            case \ApplicationBenchmark\Endpoint::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Endpoint' => array('project' => 'app/Workload.php', 'parent' => 'Illuminate\Routing\Controller', 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Routing\Controller' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Controller.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = [];
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Endpoint(...$arguments);
            case \ApplicationBenchmark\Graph::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Graph' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_0f10219d2ca7667cfba5($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Graph(...$arguments);
            case \ApplicationBenchmark\Hop::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Hop' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_d01b7763d9b206b026fa($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Hop(...$arguments);
            case \ApplicationBenchmark\Input::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Input' => array('project' => 'app/Workload.php', 'parent' => 'Illuminate\Foundation\Http\FormRequest', 'traits' => array(), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Validation\ValidatesWhenResolved', 3 => 'Stringable'), 'instantiable' => true), 'ArrayAccess' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Validation\ValidatesWhenResolved' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Validation/ValidatesWhenResolved.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Foundation\Http\Concerns\InteractsWithModels' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Concerns/InteractsWithModels.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Foundation\Http\FormRequest' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/FormRequest.php', 'parent' => 'Illuminate\Http\Request', 'traits' => array(0 => 'Illuminate\Foundation\Http\Concerns\InteractsWithModels', 1 => 'Illuminate\Validation\ValidatesWhenResolvedTrait'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Validation\ValidatesWhenResolved', 3 => 'Stringable'), 'instantiable' => true), 'Illuminate\Http\Concerns\CanBePrecognitive' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/CanBePrecognitive.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithContentTypes' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithContentTypes.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithFlashData' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithFlashData.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithInput' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithInput.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Dumpable', 1 => 'Illuminate\Support\Traits\InteractsWithData'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Request' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Request.php', 'parent' => 'Symfony\Component\HttpFoundation\Request', 'traits' => array(0 => 'Illuminate\Http\Concerns\CanBePrecognitive', 1 => 'Illuminate\Http\Concerns\InteractsWithContentTypes', 2 => 'Illuminate\Http\Concerns\InteractsWithFlashData', 3 => 'Illuminate\Http\Concerns\InteractsWithInput', 4 => 'Illuminate\Support\Traits\Conditionable', 5 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Stringable'), 'instantiable' => true), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Dumpable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/Dumpable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\InteractsWithData' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/InteractsWithData.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Validation\ValidatesWhenResolvedTrait' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidatesWhenResolvedTrait.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Symfony\Component\HttpFoundation\Request' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/symfony/http-foundation/Request.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Stringable'), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_33e49f739b5ae7a16864($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Input(...$arguments);
            case \ApplicationBenchmark\Job::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Job' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_30f8a39e4d822e207e18($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Job(...$arguments);
            case \ApplicationBenchmark\Leaf::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Leaf' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'ApplicationBenchmark\Port'), 'instantiable' => true), 'ApplicationBenchmark\Port' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = [];
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Leaf(...$arguments);
            case \ApplicationBenchmark\Listener::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Listener' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_bc16a5f1e1882090d73e($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Listener(...$arguments);
            case \ApplicationBenchmark\NestedGraph::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\NestedGraph' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_7d2a8669d730fa500d05($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\NestedGraph(...$arguments);
            case \ApplicationBenchmark\Payload::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Payload' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_9955b8d05a293c5a7329($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Payload(...$arguments);
            case \ApplicationBenchmark\Scope::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('ApplicationBenchmark\Scope' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_fb4f69bc060bc50eeecd($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \ApplicationBenchmark\Scope(...$arguments);
            case \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/ConvertEmptyStringsToNull.php', 'parent' => 'Illuminate\Foundation\Http\Middleware\TransformsRequest', 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Foundation\Http\Middleware\TransformsRequest' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/TransformsRequest.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = [];
                } finally {
                    array_pop($this->buildStack);
                }
                return new \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull(...$arguments);
            case \Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/InvokeDeferredCallbacks.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = [];
                } finally {
                    array_pop($this->buildStack);
                }
                return new \Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks(...$arguments);
            case \Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('Illuminate\Foundation\Http\Middleware\Concerns\ExcludesPaths' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/Concerns/ExcludesPaths.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/PreventRequestsDuringMaintenance.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Foundation\Http\Middleware\Concerns\ExcludesPaths'), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_d66696c634a0cd3903ad($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance(...$arguments);
            case \Illuminate\Foundation\Http\Middleware\TrimStrings::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('Illuminate\Foundation\Http\Middleware\TransformsRequest' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/TransformsRequest.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Foundation\Http\Middleware\TrimStrings' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/TrimStrings.php', 'parent' => 'Illuminate\Foundation\Http\Middleware\TransformsRequest', 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = [];
                } finally {
                    array_pop($this->buildStack);
                }
                return new \Illuminate\Foundation\Http\Middleware\TrimStrings(...$arguments);
            case \Illuminate\Http\Middleware\HandleCors::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('Illuminate\Http\Middleware\HandleCors' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Middleware/HandleCors.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_bfc46bbafb9d643e10b5($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \Illuminate\Http\Middleware\HandleCors(...$arguments);
            case \Illuminate\Http\Middleware\TrustHosts::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('Illuminate\Http\Middleware\TrustHosts' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Middleware/TrustHosts.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = $this->__elideArguments_e903813c8487df3418e4($elideParameters);
                } finally {
                    array_pop($this->buildStack);
                }
                return new \Illuminate\Http\Middleware\TrustHosts(...$arguments);
            case \Illuminate\Http\Middleware\TrustProxies::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('Illuminate\Http\Middleware\TrustProxies' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Middleware/TrustProxies.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = [];
                } finally {
                    array_pop($this->buildStack);
                }
                return new \Illuminate\Http\Middleware\TrustProxies(...$arguments);
            case \Illuminate\Http\Middleware\ValidatePathEncoding::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('Illuminate\Http\Middleware\ValidatePathEncoding' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Middleware/ValidatePathEncoding.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = [];
                } finally {
                    array_pop($this->buildStack);
                }
                return new \Illuminate\Http\Middleware\ValidatePathEncoding(...$arguments);
            case \Illuminate\Http\Middleware\ValidatePostSize::class:
                if (!self::$__elideBuildDefinitions[$concrete] ??= \Elide\Runtime\DefinitionPlan::accepts($concrete, array('Illuminate\Http\Middleware\ValidatePostSize' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Middleware/ValidatePostSize.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                    return parent::build($concrete);
                }
                $this->buildStack[] = $concrete;
                try {
                    $elideParameters = [];
                    $arguments = [];
                } finally {
                    array_pop($this->buildStack);
                }
                return new \Illuminate\Http\Middleware\ValidatePostSize(...$arguments);
        }
        return parent::build($concrete);
    }
    private function __elideArguments_9fe9bda1b6c25c3622fa($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('leaf', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['leaf'];
        } else {
            $arguments[] = $this->__elideGraph_045123bfba54bff90571();
        }
        return $arguments;
    }
    private function __elideArguments_0f10219d2ca7667cfba5($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('leaf', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['leaf'];
        } else {
            $arguments[] = $this->__elideGraph_045123bfba54bff90571();
        }
        if (\array_key_exists('branch', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['branch'];
        } else {
            $arguments[] = $this->__elideGraph_9fe9bda1b6c25c3622fa();
        }
        return $arguments;
    }
    private function __elideArguments_d01b7763d9b206b026fa($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('leaf', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['leaf'];
        } else {
            $arguments[] = $this->__elideGraph_045123bfba54bff90571();
        }
        return $arguments;
    }
    private function __elideArguments_33e49f739b5ae7a16864($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('query', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['query'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$query')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : [];
        }
        if (\array_key_exists('request', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['request'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$request')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : [];
        }
        if (\array_key_exists('attributes', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['attributes'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$attributes')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : [];
        }
        if (\array_key_exists('cookies', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['cookies'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$cookies')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : [];
        }
        if (\array_key_exists('files', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['files'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$files')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : [];
        }
        if (\array_key_exists('server', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['server'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$server')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : [];
        }
        if (\array_key_exists('content', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['content'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$content')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : null;
        }
        return $arguments;
    }
    private function __elideArguments_30f8a39e4d822e207e18($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('value', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['value'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$value')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : throw new \Illuminate\Contracts\Container\BindingResolutionException('Unresolvable dependency resolving [Parameter #0 [ <required> int $value ]] in class ApplicationBenchmark\Job');
        }
        return $arguments;
    }
    private function __elideArguments_bc16a5f1e1882090d73e($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('leaf', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['leaf'];
        } else {
            $arguments[] = $this->__elideGraph_045123bfba54bff90571();
        }
        return $arguments;
    }
    private function __elideArguments_7d2a8669d730fa500d05($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('graph', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['graph'];
        } else {
            $arguments[] = $this->__elideGraph_0f10219d2ca7667cfba5();
        }
        return $arguments;
    }
    private function __elideArguments_9955b8d05a293c5a7329($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('value', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['value'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$value')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : throw new \Illuminate\Contracts\Container\BindingResolutionException('Unresolvable dependency resolving [Parameter #0 [ <required> int $value ]] in class ApplicationBenchmark\Payload');
        }
        return $arguments;
    }
    private function __elideArguments_fb4f69bc060bc50eeecd($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('value', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['value'];
        } else {
            $arguments[] = ($elideContext = $this->getContextualConcrete('$value')) !== null ? \Illuminate\Container\Util::unwrapIfClosure($elideContext, $this) : throw new \Illuminate\Contracts\Container\BindingResolutionException('Unresolvable dependency resolving [Parameter #0 [ <required> int $value ]] in class ApplicationBenchmark\Scope');
        }
        return $arguments;
    }
    private function __elideArguments_d66696c634a0cd3903ad($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('app', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['app'];
        } else {
            $arguments[] = $this->make(\Illuminate\Contracts\Foundation\Application::class);
        }
        return $arguments;
    }
    private function __elideArguments_bfc46bbafb9d643e10b5($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('container', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['container'];
        } else {
            $arguments[] = $this->make(\Illuminate\Contracts\Container\Container::class);
        }
        if (\array_key_exists('cors', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['cors'];
        } else {
            $arguments[] = $this->make(\Fruitcake\Cors\CorsService::class);
        }
        return $arguments;
    }
    private function __elideArguments_e903813c8487df3418e4($elideParameters)
    {
        $arguments = [];
        if (\array_key_exists('app', $this->with === [] ? [] : $this->with[\array_key_last($this->with)])) {
            $arguments[] = $this->with[\array_key_last($this->with)]['app'];
        } else {
            $arguments[] = $this->make(\Illuminate\Contracts\Foundation\Application::class);
        }
        return $arguments;
    }
}
