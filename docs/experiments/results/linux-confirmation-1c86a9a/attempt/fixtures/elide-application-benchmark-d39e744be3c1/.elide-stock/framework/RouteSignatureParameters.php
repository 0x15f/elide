<?php

namespace Illuminate\Routing;

use Illuminate\Support\Reflector;
use Illuminate\Support\Str;
use ReflectionFunction;
use ReflectionMethod;
if (\Elide\Runtime\FrameworkOverlay::prepare('Illuminate\Routing\RouteSignatureParameters', array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/RouteSignatureParameters.php'), array(), array('Illuminate\Routing\RouteSignatureParameters' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/RouteSignatureParameters.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)), array())) {
    class RouteSignatureParameters
    {
        /**
         * Extract the route action's signature parameters.
         *
         * @param  array  $conditions
         * @return array
         */
        public static function fromAction(array $action, $conditions = [])
        {
            $callback = \Illuminate\Routing\RouteAction::containsSerializedClosure($action) ? \unserialize($action['uses'], ['allowed_classes' => [\Laravel\SerializableClosure\SerializableClosure::class, \Laravel\SerializableClosure\UnsignedSerializableClosure::class, \Laravel\SerializableClosure\Serializers\Native::class, \Laravel\SerializableClosure\Serializers\Signed::class, \Laravel\SerializableClosure\Support\SelfReference::class]])->getClosure() : $action['uses'];
            $parameters = \is_string($callback) ? static::class === self::class ? self::__elide_filteredSignature($callback, $conditions) : static::fromClassMethodString($callback) : (new \ReflectionFunction($callback))->getParameters();
            return match (true) {
                !empty($conditions['subClass']) => \array_filter($parameters, fn($p) => \Illuminate\Support\Reflector::isParameterSubclassOf($p, $conditions['subClass'])),
                !empty($conditions['backedEnum']) => \array_filter($parameters, fn($p) => \Illuminate\Support\Reflector::isParameterBackedEnumWithStringBackingType($p)),
                default => $parameters,
            };
        }
        /**
         * Get the parameters for the given class / method by string.
         *
         * @param  string  $uses
         * @return array
         *
         * @throws \ReflectionException
         */
        protected static function fromClassMethodString($uses)
        {
            [$class, $method] = \Illuminate\Support\Str::parseCallback($uses);
            if (!\method_exists($class, $method) && \Illuminate\Support\Reflector::isCallable($class, $method)) {
                return [];
            }
            return (new \ReflectionMethod($class, $method))->getParameters();
        }
        /**
         * Get the parameters for the given class / method by string.
         *
         * @param  string  $uses
         * @return array
         *
         * @throws \ReflectionException
         */
        private static function __elide_filteredSignature($uses, $conditions)
        {
            [$class, $method] = \Illuminate\Support\Str::parseCallback($uses);
            if (($conditions === ['subClass' => \Illuminate\Contracts\Routing\UrlRoutable::class] || $conditions === ['backedEnum' => true]) && $class . '@' . $method === $uses) {
                static $__elide_plans = array('ApplicationBenchmark\Endpoint@__invoke' => array(0 => array('ApplicationBenchmark\Endpoint' => 'ApplicationBenchmark\Endpoint', 'ApplicationBenchmark\Input' => 'ApplicationBenchmark\Input', 'ApplicationBenchmark\Graph' => 'ApplicationBenchmark\Graph', 'ApplicationBenchmark\Scope' => 'ApplicationBenchmark\Scope', 'Illuminate\Contracts\Bus\Dispatcher' => 'Illuminate\Contracts\Bus\Dispatcher', 'Illuminate\Contracts\Events\Dispatcher' => 'Illuminate\Contracts\Events\Dispatcher'), 1 => true), 'ApplicationBenchmark\Graph@value' => array(0 => array('ApplicationBenchmark\Graph' => 'ApplicationBenchmark\Graph'), 1 => true), 'ApplicationBenchmark\Hop@handle' => array(0 => array('ApplicationBenchmark\Hop' => 'ApplicationBenchmark\Hop'), 1 => true), 'ApplicationBenchmark\Input@authorize' => array(0 => array('ApplicationBenchmark\Input' => 'ApplicationBenchmark\Input'), 1 => true), 'ApplicationBenchmark\Input@rules' => array(0 => array('ApplicationBenchmark\Input' => 'ApplicationBenchmark\Input'), 1 => true), 'ApplicationBenchmark\Job@handle' => array(0 => array('ApplicationBenchmark\Job' => 'ApplicationBenchmark\Job', 'ApplicationBenchmark\Port' => 'ApplicationBenchmark\Port'), 1 => true), 'ApplicationBenchmark\Leaf@value' => array(0 => array('ApplicationBenchmark\Leaf' => 'ApplicationBenchmark\Leaf'), 1 => true), 'ApplicationBenchmark\Listener@handle' => array(0 => array('ApplicationBenchmark\Listener' => 'ApplicationBenchmark\Listener', 'ApplicationBenchmark\Payload' => 'ApplicationBenchmark\Payload'), 1 => true));
                static $__elide_sdk = array(0 => 'Illuminate\Routing\RouteSignatureParameters', 1 => 'Illuminate\Routing\RouteAction', 2 => 'Illuminate\Support\Str', 3 => 'Illuminate\Support\Reflector');
                static $__elide_graph = array('Illuminate\Routing\RouteSignatureParameters' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/RouteSignatureParameters.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Routing\RouteAction' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/RouteAction.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Str' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Str.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Reflector' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Reflection/Reflector.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Branch' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Input' => array('project' => 'app/Workload.php', 'parent' => 'Illuminate\Foundation\Http\FormRequest', 'traits' => array(), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Validation\ValidatesWhenResolved', 3 => 'Stringable'), 'instantiable' => true), 'ArrayAccess' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Validation\ValidatesWhenResolved' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Validation/ValidatesWhenResolved.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Foundation\Http\Concerns\InteractsWithModels' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Concerns/InteractsWithModels.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Foundation\Http\FormRequest' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/FormRequest.php', 'parent' => 'Illuminate\Http\Request', 'traits' => array(0 => 'Illuminate\Foundation\Http\Concerns\InteractsWithModels', 1 => 'Illuminate\Validation\ValidatesWhenResolvedTrait'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Validation\ValidatesWhenResolved', 3 => 'Stringable'), 'instantiable' => true), 'Illuminate\Http\Concerns\CanBePrecognitive' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/CanBePrecognitive.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithContentTypes' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithContentTypes.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithFlashData' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithFlashData.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithInput' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithInput.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Dumpable', 1 => 'Illuminate\Support\Traits\InteractsWithData'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Request' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Request.php', 'parent' => 'Symfony\Component\HttpFoundation\Request', 'traits' => array(0 => 'Illuminate\Http\Concerns\CanBePrecognitive', 1 => 'Illuminate\Http\Concerns\InteractsWithContentTypes', 2 => 'Illuminate\Http\Concerns\InteractsWithFlashData', 3 => 'Illuminate\Http\Concerns\InteractsWithInput', 4 => 'Illuminate\Support\Traits\Conditionable', 5 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Stringable'), 'instantiable' => true), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Dumpable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/Dumpable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\InteractsWithData' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/InteractsWithData.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Validation\ValidatesWhenResolvedTrait' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidatesWhenResolvedTrait.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Symfony\Component\HttpFoundation\Request' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/symfony/http-foundation/Request.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Stringable'), 'instantiable' => true), 'ApplicationBenchmark\Graph' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Scope' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Contracts\Bus\Dispatcher' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Bus/Dispatcher.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Events\Dispatcher' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Events/Dispatcher.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'ApplicationBenchmark\Endpoint' => array('project' => 'app/Workload.php', 'parent' => 'Illuminate\Routing\Controller', 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Routing\Controller' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Controller.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'ApplicationBenchmark\Hop' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Port' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'ApplicationBenchmark\Job' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Leaf' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'ApplicationBenchmark\Port'), 'instantiable' => true), 'ApplicationBenchmark\Payload' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Listener' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\NestedGraph' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true));
                if (isset($__elide_plans[$uses]) && ($conditions !== ['backedEnum' => true] || $__elide_plans[$uses][1])) {
                    $__elide_safe = true;
                    foreach (['Illuminate\Routing\method_exists', 'Illuminate\Support\class_exists', 'Illuminate\Support\interface_exists', 'Illuminate\Support\enum_exists', 'Illuminate\Support\is_null', 'Illuminate\Reflection\class_exists', 'Illuminate\Reflection\interface_exists', 'Illuminate\Reflection\enum_exists', 'Illuminate\Reflection\is_null'] as $__elide_helper) {
                        if (\function_exists($__elide_helper)) {
                            $__elide_safe = false;
                            break;
                        }
                    }
                    if ($__elide_safe) {
                        foreach ([...$__elide_sdk, ...$__elide_plans[$uses][0]] as $__elide_class) {
                            if (!\class_exists($__elide_class, false) && !\interface_exists($__elide_class, false) || !\Elide\Runtime\DefinitionPlan::accepts($__elide_class, $__elide_graph)) {
                                $__elide_safe = false;
                                break;
                            }
                        }
                    }
                    if ($__elide_safe) {
                        return [];
                    }
                }
            }
            if (!\method_exists($class, $method) && \Illuminate\Support\Reflector::isCallable($class, $method)) {
                return [];
            }
            return (new \ReflectionMethod($class, $method))->getParameters();
        }
    }
}
