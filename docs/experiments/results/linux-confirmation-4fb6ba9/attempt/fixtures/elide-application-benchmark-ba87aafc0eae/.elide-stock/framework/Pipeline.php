<?php

namespace Illuminate\Pipeline;

use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pipeline\Pipeline as PipelineContract;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Macroable;
use RuntimeException;
use Throwable;
if (\Elide\Runtime\FrameworkOverlay::prepare('Illuminate\Pipeline\Pipeline', array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Pipeline/Pipeline.php'), array(0 => 'Illuminate\Support\Traits\Conditionable', 1 => 'Illuminate\Support\Traits\Macroable'), array('Illuminate\Contracts\Pipeline\Pipeline' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Pipeline/Pipeline.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Pipeline\Pipeline' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Pipeline/Pipeline.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Conditionable', 1 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(0 => 'Illuminate\Contracts\Pipeline\Pipeline'), 'instantiable' => true), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false)), array(0 => 'Illuminate\Contracts\Pipeline\Pipeline'))) {
    class Pipeline implements \Illuminate\Contracts\Pipeline\Pipeline
    {
        use \Illuminate\Support\Traits\Conditionable;
        use \Illuminate\Support\Traits\Macroable;
        /**
         * The container implementation.
         *
         * @var \Illuminate\Contracts\Container\Container|null
         */
        protected $container;
        /**
         * The object being passed through the pipeline.
         *
         * @var mixed
         */
        protected $passable;
        /**
         * The array of class pipes.
         *
         * @var array
         */
        protected $pipes = [];
        /**
         * The method to call on each pipe.
         *
         * @var string
         */
        protected $method = 'handle';
        /**
         * The final callback to be executed after the pipeline ends regardless of the outcome.
         *
         * @var \Closure|null
         */
        protected $finally;
        /**
         * Indicates whether to wrap the pipeline in a database transaction.
         *
         * @var string|null|\UnitEnum|false
         */
        protected $withinTransaction = false;
        /**
         * Create a new class instance.
         */
        public function __construct(?\Illuminate\Contracts\Container\Container $container = null)
        {
            $this->container = $container;
        }
        /**
         * Set the object being sent through the pipeline.
         *
         * @param  mixed  $passable
         * @return $this
         */
        public function send($passable)
        {
            $this->passable = $passable;
            return $this;
        }
        /**
         * Set the array of pipes.
         *
         * @param  mixed  $pipes
         * @return $this
         */
        public function through($pipes)
        {
            $this->pipes = \is_array($pipes) ? $pipes : \func_get_args();
            return $this;
        }
        /**
         * Push additional pipes onto the pipeline.
         *
         * @param  mixed  $pipes
         * @return $this
         */
        public function pipe($pipes)
        {
            \array_push($this->pipes, ...\is_array($pipes) ? $pipes : \func_get_args());
            return $this;
        }
        /**
         * Set the method to call on the pipes.
         *
         * @param  string  $method
         * @return $this
         */
        public function via($method)
        {
            $this->method = $method;
            return $this;
        }
        /**
         * Run the pipeline with a final destination callback.
         *
         * @return mixed
         */
        public function then(\Closure $destination)
        {
            $pipeline = \array_reduce(\array_reverse($this->pipes()), $this->carry(), $this->prepareDestination($destination));
            try {
                return $this->withinTransaction !== false ? $this->getContainer()->make('db')->connection($this->withinTransaction)->transaction(fn() => $pipeline($this->passable)) : $pipeline($this->passable);
            } finally {
                if ($this->finally) {
                    ($this->finally)($this->passable);
                }
            }
        }
        /**
         * Run the pipeline and return the result.
         *
         * @return mixed
         */
        public function thenReturn()
        {
            return $this->then(function ($passable) {
                return $passable;
            });
        }
        /**
         * Set a final callback to be executed after the pipeline ends regardless of the outcome.
         *
         * @return $this
         */
        public function finally(\Closure $callback)
        {
            $this->finally = $callback;
            return $this;
        }
        /**
         * Get the final piece of the Closure onion.
         *
         * @return \Closure
         */
        protected function prepareDestination(\Closure $destination)
        {
            return function ($passable) use ($destination) {
                try {
                    return $destination($passable);
                } catch (\Throwable $e) {
                    return $this->handleException($passable, $e);
                }
            };
        }
        /**
         * Get a Closure that represents a slice of the application onion.
         *
         * @return \Closure
         */
        protected function carry()
        {
            return function ($stack, $pipe) {
                return function ($passable) use ($stack, $pipe) {
                    try {
                        if (\is_callable($pipe)) {
                            // If the pipe is a callable, then we will call it directly, but otherwise we
                            // will resolve the pipes out of the dependency container and call it with
                            // the appropriate method and arguments, returning the results back out.
                            return $pipe($passable, $stack);
                        } elseif (!\is_object($pipe)) {
                            [$name, $parameters] = match ($pipe) {
                                'ApplicationBenchmark\Hop', 'ApplicationBenchmark\Job', 'ApplicationBenchmark\Listener', 'Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull', 'Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks', 'Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance', 'Illuminate\Foundation\Http\Middleware\TrimStrings', 'Illuminate\Http\Middleware\HandleCors', 'Illuminate\Http\Middleware\TrustHosts', 'Illuminate\Http\Middleware\TrustProxies', 'Illuminate\Http\Middleware\ValidatePathEncoding', 'Illuminate\Http\Middleware\ValidatePostSize', '\ApplicationBenchmark\Hop', '\ApplicationBenchmark\Job', '\ApplicationBenchmark\Listener', '\Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull', '\Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks', '\Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance', '\Illuminate\Foundation\Http\Middleware\TrimStrings', '\Illuminate\Http\Middleware\HandleCors', '\Illuminate\Http\Middleware\TrustHosts', '\Illuminate\Http\Middleware\TrustProxies', '\Illuminate\Http\Middleware\ValidatePathEncoding', '\Illuminate\Http\Middleware\ValidatePostSize' => match ($this::class) {
                                    'Illuminate\Pipeline\Pipeline' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Pipeline\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Pipeline\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Pipeline\Pipeline'])) ? [$pipe, []] : $this->parsePipeString($pipe),
                                    'Illuminate\Routing\Pipeline' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Routing\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Routing\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Routing\Pipeline'])) ? [$pipe, []] : $this->parsePipeString($pipe),
                                    default => $this->parsePipeString($pipe),
                                },
                                default => $this->parsePipeString($pipe),
                            };
                            // If the pipe is a string we will parse the string and resolve the class out
                            // of the dependency injection container. We can then build a callable and
                            // execute the pipe function giving in the parameters that are required.
                            $pipe = $this->getContainer()->make($name);
                            if ($parameters === [] && match ($this::class) {
                                'Illuminate\Pipeline\Pipeline' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Pipeline\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Pipeline\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Pipeline\Pipeline'])) && isset($this->method) && $this->method === 'handle' && match (\get_debug_type($pipe)) {
                                    'ApplicationBenchmark\Hop' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Hop'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Hop', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Hop']),
                                    'ApplicationBenchmark\Job' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Job'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Job', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Job']),
                                    'ApplicationBenchmark\Listener' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Listener'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Listener', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Listener']),
                                    'Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull']),
                                    'Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks']),
                                    'Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance']),
                                    'Illuminate\Foundation\Http\Middleware\TrimStrings' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\TrimStrings'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\TrimStrings', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\TrimStrings']),
                                    'Illuminate\Http\Middleware\HandleCors' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\HandleCors'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\HandleCors', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\HandleCors']),
                                    'Illuminate\Http\Middleware\TrustHosts' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustHosts'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustHosts', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustHosts']),
                                    'Illuminate\Http\Middleware\TrustProxies' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustProxies'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustProxies', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustProxies']),
                                    'Illuminate\Http\Middleware\ValidatePathEncoding' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePathEncoding'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePathEncoding', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePathEncoding']),
                                    'Illuminate\Http\Middleware\ValidatePostSize' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePostSize'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePostSize', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePostSize']),
                                    default => false,
                                },
                                'Illuminate\Routing\Pipeline' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Routing\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Routing\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Routing\Pipeline'])) && isset($this->method) && $this->method === 'handle' && match (\get_debug_type($pipe)) {
                                    'ApplicationBenchmark\Hop' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Hop'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Hop', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Hop']),
                                    'ApplicationBenchmark\Job' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Job'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Job', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Job']),
                                    'ApplicationBenchmark\Listener' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Listener'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Listener', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Listener']),
                                    'Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull']),
                                    'Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks']),
                                    'Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance']),
                                    'Illuminate\Foundation\Http\Middleware\TrimStrings' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\TrimStrings'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\TrimStrings', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\TrimStrings']),
                                    'Illuminate\Http\Middleware\HandleCors' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\HandleCors'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\HandleCors', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\HandleCors']),
                                    'Illuminate\Http\Middleware\TrustHosts' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustHosts'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustHosts', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustHosts']),
                                    'Illuminate\Http\Middleware\TrustProxies' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustProxies'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustProxies', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustProxies']),
                                    'Illuminate\Http\Middleware\ValidatePathEncoding' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePathEncoding'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePathEncoding', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePathEncoding']),
                                    'Illuminate\Http\Middleware\ValidatePostSize' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePostSize'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePostSize', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePostSize']),
                                    default => false,
                                },
                                default => false,
                            }) {
                                $carry = $pipe->handle($passable, $stack);
                                return $this->handleCarry($carry);
                            }
                            $parameters = $parameters === [] ? [$passable, $stack] : \array_merge([$passable, $stack], $parameters);
                        } else {
                            if (match ($this::class) {
                                'Illuminate\Pipeline\Pipeline' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Pipeline\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Pipeline\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Pipeline\Pipeline'])) && isset($this->method) && $this->method === 'handle' && match (\get_debug_type($pipe)) {
                                    'ApplicationBenchmark\Hop' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Hop'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Hop', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Hop']),
                                    'ApplicationBenchmark\Job' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Job'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Job', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Job']),
                                    'ApplicationBenchmark\Listener' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Listener'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Listener', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Listener']),
                                    'Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull']),
                                    'Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks']),
                                    'Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance']),
                                    'Illuminate\Foundation\Http\Middleware\TrimStrings' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\TrimStrings'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\TrimStrings', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\TrimStrings']),
                                    'Illuminate\Http\Middleware\HandleCors' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\HandleCors'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\HandleCors', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\HandleCors']),
                                    'Illuminate\Http\Middleware\TrustHosts' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustHosts'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustHosts', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustHosts']),
                                    'Illuminate\Http\Middleware\TrustProxies' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustProxies'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustProxies', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustProxies']),
                                    'Illuminate\Http\Middleware\ValidatePathEncoding' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePathEncoding'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePathEncoding', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePathEncoding']),
                                    'Illuminate\Http\Middleware\ValidatePostSize' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePostSize'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePostSize', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePostSize']),
                                    default => false,
                                },
                                'Illuminate\Routing\Pipeline' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Routing\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Routing\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Routing\Pipeline'])) && isset($this->method) && $this->method === 'handle' && match (\get_debug_type($pipe)) {
                                    'ApplicationBenchmark\Hop' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Hop'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Hop', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Hop']),
                                    'ApplicationBenchmark\Job' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Job'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Job', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Job']),
                                    'ApplicationBenchmark\Listener' => \Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Listener'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Listener', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Listener']),
                                    'Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull']),
                                    'Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks']),
                                    'Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance']),
                                    'Illuminate\Foundation\Http\Middleware\TrimStrings' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\TrimStrings'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\TrimStrings', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\TrimStrings']),
                                    'Illuminate\Http\Middleware\HandleCors' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\HandleCors'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\HandleCors', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\HandleCors']),
                                    'Illuminate\Http\Middleware\TrustHosts' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustHosts'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustHosts', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustHosts']),
                                    'Illuminate\Http\Middleware\TrustProxies' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustProxies'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustProxies', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustProxies']),
                                    'Illuminate\Http\Middleware\ValidatePathEncoding' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePathEncoding'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePathEncoding', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePathEncoding']),
                                    'Illuminate\Http\Middleware\ValidatePostSize' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePostSize'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePostSize', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePostSize']),
                                    default => false,
                                },
                                default => false,
                            }) {
                                $carry = $pipe->handle($passable, $stack);
                                return $this->handleCarry($carry);
                            }
                            // If the pipe is already an object we'll just make a callable and pass it to
                            // the pipe as-is. There is no need to do any extra parsing and formatting
                            // since the object we're given was already a fully instantiated object.
                            $parameters = [$passable, $stack];
                        }
                        $carry = match ($this::class) {
                            'Illuminate\Pipeline\Pipeline' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Pipeline\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Pipeline\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Pipeline\Pipeline'])) && isset($this->method) && $this->method === 'handle' ? match (\get_debug_type($pipe)) {
                                'ApplicationBenchmark\Hop' => (\Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Hop'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Hop', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Hop'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'ApplicationBenchmark\Job' => (\Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Job'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Job', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Job'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'ApplicationBenchmark\Listener' => (\Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Listener'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Listener', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Listener'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Foundation\Http\Middleware\TrimStrings' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\TrimStrings'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\TrimStrings', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\TrimStrings'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\HandleCors' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\HandleCors'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\HandleCors', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\HandleCors'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\TrustHosts' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustHosts'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustHosts', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustHosts'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\TrustProxies' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustProxies'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustProxies', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustProxies'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\ValidatePathEncoding' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePathEncoding'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePathEncoding', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePathEncoding'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\ValidatePostSize' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePostSize'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePostSize', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePostSize'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                default => \method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters),
                            } : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                            'Illuminate\Routing\Pipeline' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Routing\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Routing\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Routing\Pipeline'])) && isset($this->method) && $this->method === 'handle' ? match (\get_debug_type($pipe)) {
                                'ApplicationBenchmark\Hop' => (\Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Hop'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Hop', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Hop'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'ApplicationBenchmark\Job' => (\Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Job'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Job', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Job'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'ApplicationBenchmark\Listener' => (\Elide\Generated\PipelinePlans::$accepted['ApplicationBenchmark\Listener'] ??= \Elide\Runtime\DefinitionPlan::accepts('ApplicationBenchmark\Listener', \Elide\Generated\PipelinePlans::PIPES['ApplicationBenchmark\Listener'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Foundation\Http\Middleware\TrimStrings' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Foundation\Http\Middleware\TrimStrings'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Foundation\Http\Middleware\TrimStrings', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Foundation\Http\Middleware\TrimStrings'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\HandleCors' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\HandleCors'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\HandleCors', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\HandleCors'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\TrustHosts' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustHosts'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustHosts', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustHosts'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\TrustProxies' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\TrustProxies'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\TrustProxies', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\TrustProxies'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\ValidatePathEncoding' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePathEncoding'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePathEncoding', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePathEncoding'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                'Illuminate\Http\Middleware\ValidatePostSize' => (\Elide\Generated\PipelinePlans::$accepted['Illuminate\Http\Middleware\ValidatePostSize'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Http\Middleware\ValidatePostSize', \Elide\Generated\PipelinePlans::PIPES['Illuminate\Http\Middleware\ValidatePostSize'])) ? $pipe->handle(...$parameters) : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                                default => \method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters),
                            } : (\method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters)),
                            default => \method_exists($pipe, $this->method) ? $pipe->{$this->method}(...$parameters) : $pipe(...$parameters),
                        };
                        return $this->handleCarry($carry);
                    } catch (\Throwable $e) {
                        return $this->handleException($passable, $e);
                    }
                };
            };
        }
        /**
         * Parse full pipe string to get name and parameters.
         *
         * @param  string  $pipe
         * @return array
         */
        protected function parsePipeString($pipe)
        {
            static $__elideParses = [];
            $__elideCache = \is_string($pipe) && \strlen($pipe) <= 4096 && match ($this::class) {
                'Illuminate\Pipeline\Pipeline' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Pipeline\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Pipeline\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Pipeline\Pipeline']),
                'Illuminate\Routing\Pipeline' => \Elide\Generated\PipelinePlans::$accepted['Illuminate\Routing\Pipeline'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Routing\Pipeline', \Elide\Generated\PipelinePlans::PIPELINES['Illuminate\Routing\Pipeline']),
                default => false,
            };
            if ($__elideCache && isset($__elideParses[$pipe])) {
                return $__elideParses[$pipe];
            }
            [$name, $parameters] = \array_pad(\explode(':', $pipe, 2), 2, null);
            if (!\is_null($parameters)) {
                $parameters = \explode(',', $parameters);
            } else {
                $parameters = [];
            }
            if ($__elideCache && \count($__elideParses) < 64) {
                return $__elideParses[$pipe] = [$name, $parameters];
            }
            return [$name, $parameters];
        }
        /**
         * Get the array of configured pipes.
         *
         * @return array
         */
        protected function pipes()
        {
            return $this->pipes;
        }
        /**
         * Execute each pipeline step within a database transaction.
         *
         * @param  string|null|\UnitEnum|false  $withinTransaction
         * @return $this
         */
        public function withinTransaction($withinTransaction = null)
        {
            $this->withinTransaction = $withinTransaction;
            return $this;
        }
        /**
         * Get the container instance.
         *
         * @return \Illuminate\Contracts\Container\Container
         *
         * @throws \RuntimeException
         */
        protected function getContainer()
        {
            if (!$this->container) {
                throw new \RuntimeException('A container instance has not been passed to the Pipeline.');
            }
            return $this->container;
        }
        /**
         * Set the container instance.
         *
         * @return $this
         */
        public function setContainer(\Illuminate\Contracts\Container\Container $container)
        {
            $this->container = $container;
            return $this;
        }
        /**
         * Handle the value returned from each pipe before passing it to the next.
         *
         * @param  mixed  $carry
         * @return mixed
         */
        protected function handleCarry($carry)
        {
            return $carry;
        }
        /**
         * Handle the given exception.
         *
         * @param  mixed  $passable
         * @return mixed
         *
         * @throws \Throwable
         */
        protected function handleException($passable, \Throwable $e)
        {
            throw $e;
        }
    }
}
