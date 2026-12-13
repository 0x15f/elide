<?php

namespace Illuminate\Routing;

use BackedEnum;
use Closure;
use Illuminate\Container\Container;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware as MiddlewareAttribute;
use Illuminate\Routing\Attributes\Controllers\WithoutMiddleware;
use Illuminate\Routing\Contracts\CallableDispatcher;
use Illuminate\Routing\Contracts\ControllerDispatcher as ControllerDispatcherContract;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Routing\Matching\HostValidator;
use Illuminate\Routing\Matching\MethodValidator;
use Illuminate\Routing\Matching\SchemeValidator;
use Illuminate\Routing\Matching\UriValidator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Macroable;
use InvalidArgumentException;
use Laravel\SerializableClosure\SerializableClosure;
use LogicException;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionException;
use Symfony\Component\Routing\Route as SymfonyRoute;
use function Illuminate\Support\enum_value;
if (\Elide\Runtime\FrameworkOverlay::prepare('Illuminate\Routing\Route', array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Route.php'), array(0 => 'Illuminate\Support\Traits\Conditionable', 1 => 'Illuminate\Routing\CreatesRegularExpressionRouteConstraints', 2 => 'Illuminate\Routing\FiltersControllerMiddleware', 3 => 'Illuminate\Support\Traits\Macroable', 4 => 'Illuminate\Routing\ResolvesRouteDependencies'), array('Illuminate\Routing\CreatesRegularExpressionRouteConstraints' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/CreatesRegularExpressionRouteConstraints.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Routing\FiltersControllerMiddleware' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/FiltersControllerMiddleware.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Routing\ResolvesRouteDependencies' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/ResolvesRouteDependencies.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Routing\Route' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Route.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Routing\CreatesRegularExpressionRouteConstraints', 1 => 'Illuminate\Routing\FiltersControllerMiddleware', 2 => 'Illuminate\Routing\ResolvesRouteDependencies', 3 => 'Illuminate\Support\Traits\Conditionable', 4 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false)), array())) {
    class Route
    {
        use \Illuminate\Support\Traits\Conditionable, \Illuminate\Routing\CreatesRegularExpressionRouteConstraints, \Illuminate\Routing\FiltersControllerMiddleware, \Illuminate\Support\Traits\Macroable, \Illuminate\Routing\ResolvesRouteDependencies;
        /**
         * The URI pattern the route responds to.
         *
         * @var string
         */
        public $uri;
        /**
         * The HTTP methods the route responds to.
         *
         * @var array
         */
        public $methods;
        /**
         * The route action array.
         *
         * @var array
         */
        public $action;
        /**
         * Indicates whether the route is a fallback route.
         *
         * @var bool
         */
        public $isFallback = false;
        /**
         * The controller instance.
         *
         * @var mixed
         */
        public $controller;
        /**
         * The default values for the route.
         *
         * @var array
         */
        public $defaults = [];
        /**
         * The regular expression requirements.
         *
         * @var array
         */
        public $wheres = [];
        /**
         * The array of matched parameters.
         *
         * @var array|null
         */
        public $parameters;
        /**
         * The parameter names for the route.
         *
         * @var array|null
         */
        public $parameterNames;
        /**
         * The array of the matched parameters' original values.
         *
         * @var array|null
         */
        protected $originalParameters;
        /**
         * Indicates "trashed" models can be retrieved when resolving implicit model bindings for this route.
         *
         * @var bool
         */
        protected $withTrashedBindings = false;
        /**
         * Indicates the maximum number of seconds the route should acquire a session lock for.
         *
         * @var int|null
         */
        protected $lockSeconds;
        /**
         * Indicates the maximum number of seconds the route should wait while attempting to acquire a session lock.
         *
         * @var int|null
         */
        protected $waitSeconds;
        /**
         * The computed gathered middleware.
         *
         * @var array|null
         */
        public $computedMiddleware;
        /**
         * The compiled version of the route.
         *
         * @var \Symfony\Component\Routing\CompiledRoute
         */
        public $compiled;
        /**
         * The router instance used by the route.
         *
         * @var \Illuminate\Routing\Router
         */
        protected $router;
        /**
         * The container instance used by the route.
         *
         * @var \Illuminate\Container\Container
         */
        protected $container;
        /**
         * The fields that implicit binding should use for a given parameter.
         *
         * @var array
         */
        protected $bindingFields = [];
        /**
         * The validators used by the routes.
         *
         * @var array|null
         */
        public static $validators;
        /**
         * Create a new Route instance.
         *
         * @param  array|string  $methods
         * @param  string  $uri
         * @param  \Closure|array  $action
         */
        public function __construct($methods, $uri, $action)
        {
            $this->uri = $uri;
            $this->methods = (array) $methods;
            $this->action = \Illuminate\Support\Arr::except($this->parseAction($action), ['prefix']);
            if (\in_array('GET', $this->methods) && !\in_array('HEAD', $this->methods)) {
                $this->methods[] = 'HEAD';
            }
            $this->prefix(\is_array($action) ? \Illuminate\Support\Arr::get($action, 'prefix') : '');
        }
        /**
         * Parse the route action into a standard array.
         *
         * @param  callable|array|null  $action
         * @return array
         *
         * @throws \UnexpectedValueException
         */
        protected function parseAction($action)
        {
            return \Illuminate\Routing\RouteAction::parse($this->uri, $action);
        }
        /**
         * Run the route action and return the response.
         *
         * @return mixed
         */
        public function run()
        {
            $this->container = $this->container ?: new \Illuminate\Container\Container();
            try {
                if ($this->isControllerAction()) {
                    return $this->runController();
                }
                return $this->runCallable();
            } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
                return $e->getResponse();
            }
        }
        /**
         * Checks whether the route's action is a controller.
         *
         * @return bool
         */
        protected function isControllerAction()
        {
            return \is_string($this->action['uses']) && !$this->isSerializedClosure();
        }
        /**
         * Run the route action and return the response.
         *
         * @return mixed
         */
        protected function runCallable()
        {
            $callable = $this->action['uses'];
            if ($this->isSerializedClosure()) {
                $callable = \unserialize($this->action['uses'], ['allowed_classes' => [\Laravel\SerializableClosure\SerializableClosure::class, \Laravel\SerializableClosure\UnsignedSerializableClosure::class, \Laravel\SerializableClosure\Serializers\Native::class, \Laravel\SerializableClosure\Serializers\Signed::class, \Laravel\SerializableClosure\Support\SelfReference::class]])->getClosure();
            }
            return $this->container[\Illuminate\Routing\Contracts\CallableDispatcher::class]->dispatch($this, $callable);
        }
        /**
         * Determine if the route action is a serialized Closure.
         *
         * @return bool
         */
        protected function isSerializedClosure()
        {
            return \Illuminate\Routing\RouteAction::containsSerializedClosure($this->action);
        }
        /**
         * Run the route action and return the response.
         *
         * @return mixed
         *
         * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
         */
        protected function runController()
        {
            return $this->controllerDispatcher()->dispatch($this, $this->getController(), $this->getControllerMethod());
        }
        /**
         * Get the controller instance for the route.
         *
         * @return mixed
         *
         * @throws \Illuminate\Contracts\Container\BindingResolutionException
         */
        public function getController()
        {
            if (!$this->isControllerAction()) {
                return null;
            }
            if (!$this->controller) {
                $class = $this->getControllerClass();
                $this->controller = $this->container->make(\ltrim($class, '\\'));
            }
            return $this->controller;
        }
        /**
         * Get the controller class used for the route.
         *
         * @return string|null
         */
        public function getControllerClass()
        {
            return $this->isControllerAction() ? $this->parseControllerCallback()[0] : null;
        }
        /**
         * Get the controller method used for the route.
         *
         * @return string
         */
        protected function getControllerMethod()
        {
            return $this->parseControllerCallback()[1];
        }
        /**
         * Parse the controller.
         *
         * @return array
         */
        protected function parseControllerCallback()
        {
            return \Illuminate\Support\Str::parseCallback($this->action['uses']);
        }
        /**
         * Flush the cached container instance on the route.
         *
         * @return void
         */
        public function flushController()
        {
            $this->computedMiddleware = null;
            $this->controller = null;
        }
        /**
         * Determine if the route matches a given request.
         *
         * @param  bool  $includingMethod
         * @return bool
         */
        public function matches(\Illuminate\Http\Request $request, $includingMethod = true)
        {
            $this->compileRoute();
            foreach (self::getValidators() as $validator) {
                if (!$includingMethod && $validator instanceof \Illuminate\Routing\Matching\MethodValidator) {
                    continue;
                }
                if (!$validator->matches($this, $request)) {
                    return false;
                }
            }
            return true;
        }
        /**
         * Compile the route into a Symfony CompiledRoute instance.
         *
         * @return \Symfony\Component\Routing\CompiledRoute
         */
        protected function compileRoute()
        {
            if (!$this->compiled) {
                $this->compiled = $this->toSymfonyRoute()->compile();
            }
            return $this->compiled;
        }
        /**
         * Bind the route to a given request for execution.
         *
         * @return $this
         */
        public function bind(\Illuminate\Http\Request $request)
        {
            $this->compileRoute();
            $this->parameters = (new \Illuminate\Routing\RouteParameterBinder($this))->parameters($request);
            $this->originalParameters = $this->parameters;
            return $this;
        }
        /**
         * Determine if the route has parameters.
         *
         * @return bool
         */
        public function hasParameters()
        {
            return isset($this->parameters);
        }
        /**
         * Determine a given parameter exists from the route.
         *
         * @param  string  $name
         * @return bool
         */
        public function hasParameter($name)
        {
            if ($this->hasParameters()) {
                return \array_key_exists($name, $this->parameters());
            }
            return false;
        }
        /**
         * Get a given parameter from the route.
         *
         * @param  string  $name
         * @param  string|object|null  $default
         * @return string|object|null
         */
        public function parameter($name, $default = null)
        {
            return \Illuminate\Support\Arr::get($this->parameters(), $name, $default);
        }
        /**
         * Get original value of a given parameter from the route.
         *
         * @param  string  $name
         * @param  string|null  $default
         * @return string|null
         */
        public function originalParameter($name, $default = null)
        {
            return \Illuminate\Support\Arr::get($this->originalParameters(), $name, $default);
        }
        /**
         * Set a parameter to the given value.
         *
         * @param  string  $name
         * @param  string|object|null  $value
         * @return void
         */
        public function setParameter($name, $value)
        {
            $this->parameters();
            $this->parameters[$name] = $value;
        }
        /**
         * Unset a parameter on the route if it is set.
         *
         * @param  string  $name
         * @return void
         */
        public function forgetParameter($name)
        {
            $this->parameters();
            unset($this->parameters[$name]);
        }
        /**
         * Get the key / value list of parameters for the route.
         *
         * @return array
         *
         * @throws \LogicException
         */
        public function parameters()
        {
            if (isset($this->parameters)) {
                return $this->parameters;
            }
            throw new \LogicException('Route is not bound.');
        }
        /**
         * Get the key / value list of original parameters for the route.
         *
         * @return array
         *
         * @throws \LogicException
         */
        public function originalParameters()
        {
            if (isset($this->originalParameters)) {
                return $this->originalParameters;
            }
            throw new \LogicException('Route is not bound.');
        }
        /**
         * Get the key / value list of parameters without null values.
         *
         * @return array
         */
        public function parametersWithoutNulls()
        {
            return \array_filter($this->parameters(), fn($p) => !\is_null($p));
        }
        /**
         * Get all of the parameter names for the route.
         *
         * @return array
         */
        public function parameterNames()
        {
            return $this->parameterNames ?? $this->parameterNames = $this->compileParameterNames();
        }
        /**
         * Get the parameter names for the route.
         *
         * @return array
         */
        protected function compileParameterNames()
        {
            \preg_match_all('/\{(.*?)\}/', $this->getDomain() . $this->uri, $matches);
            return \array_map(fn($m) => \trim($m, '?'), $matches[1]);
        }
        /**
         * Get the parameters that are listed in the route / controller signature.
         *
         * @param  array  $conditions
         * @return array
         */
        public function signatureParameters($conditions = [])
        {
            if (\is_string($conditions)) {
                $conditions = ['subClass' => $conditions];
            }
            return \Illuminate\Routing\RouteSignatureParameters::fromAction($this->action, $conditions);
        }
        /**
         * Get the binding field for the given parameter.
         *
         * @param  string|int  $parameter
         * @return string|null
         */
        public function bindingFieldFor($parameter)
        {
            $fields = \is_int($parameter) ? \array_values($this->bindingFields) : $this->bindingFields;
            return $fields[$parameter] ?? null;
        }
        /**
         * Get the binding fields for the route.
         *
         * @return array
         */
        public function bindingFields()
        {
            return $this->bindingFields ?? [];
        }
        /**
         * Set the binding fields for the route.
         *
         * @return $this
         */
        public function setBindingFields(array $bindingFields)
        {
            $this->bindingFields = $bindingFields;
            return $this;
        }
        /**
         * Get the parent parameter of the given parameter.
         *
         * @param  string  $parameter
         * @return string|null
         */
        public function parentOfParameter($parameter)
        {
            $key = \array_search($parameter, \array_keys($this->parameters));
            if ($key === 0 || $key === false) {
                return;
            }
            return \array_values($this->parameters)[$key - 1];
        }
        /**
         * Allow "trashed" models to be retrieved when resolving implicit model bindings for this route.
         *
         * @param  bool  $withTrashed
         * @return $this
         */
        public function withTrashed($withTrashed = true)
        {
            $this->withTrashedBindings = $withTrashed;
            return $this;
        }
        /**
         * Determines if the route allows "trashed" models to be retrieved when resolving implicit model bindings.
         *
         * @return bool
         */
        public function allowsTrashedBindings()
        {
            return $this->withTrashedBindings;
        }
        /**
         * Set a default value for the route.
         *
         * @param  string  $key
         * @param  mixed  $value
         * @return $this
         */
        public function defaults($key, $value)
        {
            $this->defaults[$key] = $value;
            return $this;
        }
        /**
         * Set the default values for the route.
         *
         * @return $this
         */
        public function setDefaults(array $defaults)
        {
            $this->defaults = $defaults;
            return $this;
        }
        /**
         * Set a regular expression requirement on the route.
         *
         * @param  array|string  $name
         * @param  string|null  $expression
         * @return $this
         */
        public function where($name, $expression = null)
        {
            foreach ($this->parseWhere($name, $expression) as $name => $expression) {
                $this->wheres[$name] = $expression;
            }
            return $this;
        }
        /**
         * Parse arguments to the where method into an array.
         *
         * @param  array|string  $name
         * @param  string  $expression
         * @return array
         */
        protected function parseWhere($name, $expression)
        {
            return \is_array($name) ? $name : [$name => $expression];
        }
        /**
         * Set a list of regular expression requirements on the route.
         *
         * @return $this
         */
        public function setWheres(array $wheres)
        {
            foreach ($wheres as $name => $expression) {
                $this->where($name, $expression);
            }
            return $this;
        }
        /**
         * Mark this route as a fallback route.
         *
         * @return $this
         */
        public function fallback()
        {
            $this->isFallback = true;
            return $this;
        }
        /**
         * Set the fallback value.
         *
         * @param  bool  $isFallback
         * @return $this
         */
        public function setFallback($isFallback)
        {
            $this->isFallback = $isFallback;
            return $this;
        }
        /**
         * Get the HTTP verbs the route responds to.
         *
         * @return array
         */
        public function methods()
        {
            return $this->methods;
        }
        /**
         * Determine if the route only responds to HTTP requests.
         *
         * @return bool
         */
        public function httpOnly()
        {
            return \in_array('http', $this->action, true);
        }
        /**
         * Determine if the route only responds to HTTPS requests.
         *
         * @return bool
         */
        public function httpsOnly()
        {
            return $this->secure();
        }
        /**
         * Determine if the route only responds to HTTPS requests.
         *
         * @return bool
         */
        public function secure()
        {
            return \in_array('https', $this->action, true);
        }
        /**
         * Get or set the domain for the route.
         *
         * @param  \BackedEnum|string|null  $domain
         * @return ($domain is null ? string|null : $this)
         *
         * @throws \InvalidArgumentException
         */
        public function domain($domain = null)
        {
            if (\is_null($domain)) {
                return $this->getDomain();
            }
            if ($domain instanceof \BackedEnum && !\is_string($domain = $domain->value)) {
                throw new \InvalidArgumentException('Enum must be string backed.');
            }
            $parsed = \Illuminate\Routing\RouteUri::parse($domain);
            $this->action['domain'] = $parsed->uri;
            $this->bindingFields = \array_merge($this->bindingFields, $parsed->bindingFields);
            return $this;
        }
        /**
         * Get the domain defined for the route.
         *
         * @return string|null
         */
        public function getDomain()
        {
            return isset($this->action['domain']) ? \str_replace(['http://', 'https://'], '', $this->action['domain']) : null;
        }
        /**
         * Get the prefix of the route instance.
         *
         * @return string|null
         */
        public function getPrefix()
        {
            return $this->action['prefix'] ?? null;
        }
        /**
         * Add a prefix to the route URI.
         *
         * @param  string|null  $prefix
         * @return $this
         */
        public function prefix($prefix)
        {
            $prefix ??= '';
            $this->updatePrefixOnAction($prefix);
            $uri = \rtrim($prefix, '/') . '/' . \ltrim($this->uri, '/');
            return $this->setUri($uri !== '/' ? \trim($uri, '/') : $uri);
        }
        /**
         * Update the "prefix" attribute on the action array.
         *
         * @param  string  $prefix
         * @return void
         */
        protected function updatePrefixOnAction($prefix)
        {
            if (!empty($newPrefix = \trim(\rtrim($prefix, '/') . '/' . \ltrim($this->action['prefix'] ?? '', '/'), '/'))) {
                $this->action['prefix'] = $newPrefix;
            }
        }
        /**
         * Get the URI associated with the route.
         *
         * @return string
         */
        public function uri()
        {
            return $this->uri;
        }
        /**
         * Set the URI that the route responds to.
         *
         * @param  string  $uri
         * @return $this
         */
        public function setUri($uri)
        {
            $this->uri = $this->parseUri($uri);
            return $this;
        }
        /**
         * Parse the route URI and normalize / store any implicit binding fields.
         *
         * @param  string  $uri
         * @return string
         */
        protected function parseUri($uri)
        {
            $this->bindingFields = [];
            return \tap(\Illuminate\Routing\RouteUri::parse($uri), function ($uri) {
                $this->bindingFields = $uri->bindingFields;
            })->uri;
        }
        /**
         * Get the name of the route instance.
         *
         * @return string|null
         */
        public function getName()
        {
            return $this->action['as'] ?? null;
        }
        /**
         * Add or change the route name.
         *
         * @param  \BackedEnum|string  $name
         * @return $this
         *
         * @throws \InvalidArgumentException
         */
        public function name($name)
        {
            if ($name instanceof \BackedEnum && !\is_string($name = $name->value)) {
                throw new \InvalidArgumentException('Enum must be string backed.');
            }
            $this->action['as'] = isset($this->action['as']) ? $this->action['as'] . $name : $name;
            return $this;
        }
        /**
         * Determine whether the route's name matches the given patterns.
         *
         * @param  mixed  ...$patterns
         * @return bool
         */
        public function named(...$patterns)
        {
            if (\is_null($routeName = $this->getName())) {
                return false;
            }
            return \array_any($patterns, fn($pattern) => \Illuminate\Support\Str::is($pattern, $routeName));
        }
        /**
         * Set the handler for the route.
         *
         * @param  \Closure|array|string  $action
         * @return $this
         */
        public function uses($action)
        {
            if (\is_array($action)) {
                $action = $action[0] . '@' . $action[1];
            }
            $action = \is_string($action) ? $this->addGroupNamespaceToStringUses($action) : $action;
            return $this->setAction(\array_merge($this->action, $this->parseAction(['uses' => $action, 'controller' => $action])));
        }
        /**
         * Parse a string based action for the "uses" fluent method.
         *
         * @param  string  $action
         * @return string
         */
        protected function addGroupNamespaceToStringUses($action)
        {
            $groupStack = \last($this->router->getGroupStack());
            if (isset($groupStack['namespace']) && !\str_starts_with($action, '\\')) {
                return $groupStack['namespace'] . '\\' . $action;
            }
            return $action;
        }
        /**
         * Get the action name for the route.
         *
         * @return string
         */
        public function getActionName()
        {
            return $this->action['controller'] ?? 'Closure';
        }
        /**
         * Get the method name of the route action.
         *
         * @return string
         */
        public function getActionMethod()
        {
            return \Illuminate\Support\Arr::last(\explode('@', $this->getActionName()));
        }
        /**
         * Get the action array or one of its properties for the route.
         *
         * @param  string|null  $key
         * @return mixed
         */
        public function getAction($key = null)
        {
            return \Illuminate\Support\Arr::get($this->action, $key);
        }
        /**
         * Set the action array for the route.
         *
         * @return $this
         */
        public function setAction(array $action)
        {
            $this->action = $action;
            if (isset($this->action['domain'])) {
                $this->domain($this->action['domain']);
            }
            if (isset($this->action['can'])) {
                foreach ($this->action['can'] as $can) {
                    $this->can($can[0], $can[1] ?? []);
                }
            }
            return $this;
        }
        /**
         * Get the value of the action that should be taken on a missing model exception.
         *
         * @return \Closure|null
         */
        public function getMissing()
        {
            $missing = $this->action['missing'] ?? null;
            return \is_string($missing) && \Illuminate\Support\Str::startsWith($missing, ['O:47:"Laravel\SerializableClosure\SerializableClosure', 'O:55:"Laravel\SerializableClosure\UnsignedSerializableClosure']) ? \unserialize($missing, ['allowed_classes' => [\Laravel\SerializableClosure\SerializableClosure::class, \Laravel\SerializableClosure\UnsignedSerializableClosure::class, \Laravel\SerializableClosure\Serializers\Native::class, \Laravel\SerializableClosure\Serializers\Signed::class, \Laravel\SerializableClosure\Support\SelfReference::class]]) : $missing;
        }
        /**
         * Define the callable that should be invoked on a missing model exception.
         *
         * @param  \Closure  $missing
         * @return $this
         */
        public function missing($missing)
        {
            $this->action['missing'] = $missing;
            return $this;
        }
        /**
         * Get all middleware, including the ones from the controller.
         *
         * @return array
         */
        public function gatherMiddleware()
        {
            if (!\is_null($this->computedMiddleware)) {
                return $this->computedMiddleware;
            }
            $this->computedMiddleware = [];
            return $this->computedMiddleware = \Illuminate\Routing\Router::uniqueMiddleware(\array_merge($this->middleware(), $this->controllerMiddleware()));
        }
        /**
         * Get or set the middlewares attached to the route.
         *
         * @param  array|string|null  $middleware
         * @return ($middleware is null ? array : $this)
         */
        public function middleware($middleware = null)
        {
            if (\is_null($middleware)) {
                return (array) ($this->action['middleware'] ?? []);
            }
            if (!\is_array($middleware)) {
                $middleware = \func_get_args();
            }
            foreach ($middleware as $index => $value) {
                $middleware[$index] = (string) $value;
            }
            $this->action['middleware'] = \array_merge((array) ($this->action['middleware'] ?? []), $middleware);
            return $this;
        }
        /**
         * Specify that the "Authorize" / "can" middleware should be applied to the route with the given options.
         *
         * @param  \UnitEnum|string  $ability
         * @param  array|string  $models
         * @return $this
         */
        public function can($ability, $models = [])
        {
            $ability = \Illuminate\Support\enum_value($ability);
            return empty($models) ? $this->middleware(['can:' . $ability]) : $this->middleware(['can:' . $ability . ',' . \implode(',', \Illuminate\Support\Arr::wrap($models))]);
        }
        /**
         * Get the middleware for the route's controller.
         *
         * @return array
         */
        public function controllerMiddleware()
        {
            if (!$this->isControllerAction()) {
                return [];
            }
            [$controllerClass, $controllerMethod] = [$this->getControllerClass(), $this->getControllerMethod()];
            $attributeMiddleware = $this->attributeProvidedControllerMiddleware($controllerClass, $controllerMethod);
            return match (true) {
                \is_a($controllerClass, \Illuminate\Routing\Controllers\HasMiddleware::class, true) => \array_merge($this->staticallyProvidedControllerMiddleware($controllerClass, $controllerMethod), $attributeMiddleware),
                \method_exists($controllerClass, 'getMiddleware') => \array_merge($this->controllerDispatcher()->getMiddleware($this->getController(), $controllerMethod), $attributeMiddleware),
                default => $attributeMiddleware,
            };
        }
        /**
         * Get the statically provided controller middleware for the given class and method.
         *
         * @return array
         */
        protected function staticallyProvidedControllerMiddleware(string $class, string $method)
        {
            return (new \Illuminate\Support\Collection($class::middleware()))->map(function ($middleware) {
                return $middleware instanceof \Illuminate\Routing\Controllers\Middleware ? $middleware : new \Illuminate\Routing\Controllers\Middleware($middleware);
            })->reject(function ($middleware) use ($method) {
                return static::methodExcludedByOptions($method, ['only' => $middleware->only, 'except' => $middleware->except]);
            })->map->middleware->flatten()->values()->all();
        }
        /**
         * Get the attribute provided controller middleware for the given class and method.
         *
         * @return array
         */
        protected function attributeProvidedControllerMiddleware(string $class, string $method)
        {
            try {
                $reflectionClass = new \ReflectionClass($class);
                $reflectionMethod = $reflectionClass->getMethod($method);
            } catch (\ReflectionException) {
                return [];
            }
            $attributes = new \Illuminate\Support\Collection();
            $current = $reflectionClass;
            while ($current) {
                $classAttributes = \array_reverse($current->getAttributes(\Illuminate\Routing\Attributes\Controllers\Middleware::class, \ReflectionAttribute::IS_INSTANCEOF));
                foreach ($classAttributes as $attribute) {
                    $attributes->prepend($attribute);
                }
                $current = $current->getParentClass();
            }
            return $attributes->merge($reflectionMethod->getAttributes(\Illuminate\Routing\Attributes\Controllers\Middleware::class, \ReflectionAttribute::IS_INSTANCEOF))->map(function (\ReflectionAttribute $attribute) use ($method) {
                $instance = $attribute->newInstance();
                return static::methodExcludedByOptions($method, ['only' => $instance->only, 'except' => $instance->except]) ? null : $instance->middleware;
            })->filter()->values()->all();
        }
        /**
         * Get the excluded middleware for the route's controller.
         *
         * @return array
         */
        public function excludedControllerMiddleware()
        {
            static $__elidePlainActions, $__elideActionMetadata; if ($__elidePlainActions && $this::class === self::class && isset($this->action) && \is_array($this->action) && isset($this->action['uses']) && \is_string($this->action['uses']) && !\function_exists('Illuminate\Routing\is_string') && !\function_exists('Illuminate\Support\is_null') && !\function_exists('Illuminate\Support\is_iterable') && !\function_exists('Illuminate\Support\str_starts_with') && !\function_exists('Illuminate\Support\str_contains') && !\function_exists('Illuminate\Support\explode')) { $parts = \explode('@', $this->action['uses'], 2); if (isset($parts[1]) && isset(self::__ELIDE_EMPTY_EXCLUSION_PLANS[$parts[0]][$parts[1]])) { return $this->attributeProvidedControllerMiddlewareExclusions($parts[0], $parts[1]); } } if (!$this->isControllerAction()) {
                return [];
            }
            [$controllerClass, $controllerMethod] = [$this->getControllerClass(), $this->getControllerMethod()];
            if ($__elidePlainActions === null && $this::class === self::class && !\function_exists('Illuminate\Routing\is_string') && !\function_exists('Illuminate\Support\is_null') && !\function_exists('Illuminate\Support\is_iterable') && !\function_exists('Illuminate\Support\str_starts_with') && !\function_exists('Illuminate\Support\str_contains') && !\function_exists('Illuminate\Support\explode') && ($__elideActionMetadata ??= \class_exists('Illuminate\Routing\RouteAction', false) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Routing\RouteAction', self::__ELIDE_EMPTY_EXCLUSION_DEFINITIONS) && \class_exists('Illuminate\Support\Str', false) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Str', self::__ELIDE_EMPTY_EXCLUSION_DEFINITIONS) && \function_exists('is_array') && (new \ReflectionFunction('is_array'))->isInternal() && \function_exists('is_string') && (new \ReflectionFunction('is_string'))->isInternal() && \function_exists('is_null') && (new \ReflectionFunction('is_null'))->isInternal() && \function_exists('is_iterable') && (new \ReflectionFunction('is_iterable'))->isInternal() && \function_exists('str_starts_with') && (new \ReflectionFunction('str_starts_with'))->isInternal() && \function_exists('str_contains') && (new \ReflectionFunction('str_contains'))->isInternal() && \function_exists('explode') && (new \ReflectionFunction('explode'))->isInternal()) && isset($this->action) && \is_array($this->action) && isset($this->action['uses']) && \is_string($this->action['uses']) && \is_string($controllerClass) && \is_string($controllerMethod) && $this->action['uses'] === $controllerClass . '@' . $controllerMethod && isset(self::__ELIDE_EMPTY_EXCLUSION_PLANS[$controllerClass][$controllerMethod])) { $__elidePlainActions = true; } return $this->attributeProvidedControllerMiddlewareExclusions($controllerClass, $controllerMethod);
        }
        /**
         * Get the attribute provided excluded controller middleware for the given class and method.
         */
        protected function attributeProvidedControllerMiddlewareExclusions(string $class, string $method): array
        {
            if (isset(self::__ELIDE_EMPTY_EXCLUSION_PLANS[$class][$method]) && \class_exists($class, false) && \class_exists(\Elide\Runtime\DefinitionPlan::class, false) && \class_exists('Illuminate\Support\Collection', false) && \class_exists('Illuminate\Support\Arr', false) && \class_exists('Illuminate\Routing\Attributes\Controllers\WithoutMiddleware', false) && !\function_exists('Illuminate\Support\array_merge') && !\function_exists('Illuminate\Support\array_filter') && !\function_exists('Illuminate\Support\array_values') && !\function_exists('Illuminate\Support\array_keys') && !\function_exists('Illuminate\Support\array_map') && !\function_exists('Illuminate\Support\array_combine') && !\function_exists('Illuminate\Support\is_array') && !\function_exists('Illuminate\Support\Traits\is_null') && !\function_exists('Illuminate\Support\Traits\is_scalar') && (self::$__elideEmptyExclusionDefinitions['Illuminate\Support\Collection'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Collection', self::__ELIDE_EMPTY_EXCLUSION_DEFINITIONS)) && (self::$__elideEmptyExclusionDefinitions['Illuminate\Support\Arr'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Arr', self::__ELIDE_EMPTY_EXCLUSION_DEFINITIONS)) && (self::$__elideEmptyExclusionDefinitions['Illuminate\Routing\Attributes\Controllers\WithoutMiddleware'] ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Routing\Attributes\Controllers\WithoutMiddleware', self::__ELIDE_EMPTY_EXCLUSION_DEFINITIONS)) && self::$__elideEmptyExclusionDefinitions[$class] ??= \Elide\Runtime\DefinitionPlan::accepts($class, self::__ELIDE_EMPTY_EXCLUSION_DEFINITIONS)) {
                return [];
            }
            try {
                $reflectionClass = new \ReflectionClass($class);
                $reflectionMethod = $reflectionClass->getMethod($method);
            } catch (\ReflectionException) {
                return [];
            }
            $attributes = new \Illuminate\Support\Collection();
            $current = $reflectionClass;
            while ($current) {
                $classAttributes = \array_reverse($current->getAttributes(\Illuminate\Routing\Attributes\Controllers\WithoutMiddleware::class, \ReflectionAttribute::IS_INSTANCEOF));
                foreach ($classAttributes as $attribute) {
                    $attributes->prepend($attribute);
                }
                $current = $current->getParentClass();
            }
            return $attributes->merge($reflectionMethod->getAttributes(\Illuminate\Routing\Attributes\Controllers\WithoutMiddleware::class, \ReflectionAttribute::IS_INSTANCEOF))->map(function (\ReflectionAttribute $attribute) use ($method) {
                $instance = $attribute->newInstance();
                return static::methodExcludedByOptions($method, ['only' => $instance->only, 'except' => $instance->except]) ? null : $instance->middleware;
            })->filter()->values()->all();
        }
        /**
         * Specify middleware that should be removed from the given route.
         *
         * @param  array|string  $middleware
         * @return $this
         */
        public function withoutMiddleware($middleware)
        {
            $this->action['excluded_middleware'] = \array_merge((array) ($this->action['excluded_middleware'] ?? []), \Illuminate\Support\Arr::wrap($middleware));
            return $this;
        }
        /**
         * Get the middleware that should be removed from the route.
         *
         * @return array
         */
        public function excludedMiddleware()
        {
            return \array_merge((array) ($this->action['excluded_middleware'] ?? []), $this->excludedControllerMiddleware());
        }
        /**
         * Indicate that the route should enforce scoping of multiple implicit Eloquent bindings.
         *
         * @return $this
         */
        public function scopeBindings()
        {
            $this->action['scope_bindings'] = true;
            return $this;
        }
        /**
         * Indicate that the route should not enforce scoping of multiple implicit Eloquent bindings.
         *
         * @return $this
         */
        public function withoutScopedBindings()
        {
            $this->action['scope_bindings'] = false;
            return $this;
        }
        /**
         * Determine if the route should enforce scoping of multiple implicit Eloquent bindings.
         *
         * @return bool
         */
        public function enforcesScopedBindings()
        {
            return (bool) ($this->action['scope_bindings'] ?? false);
        }
        /**
         * Determine if the route should prevent scoping of multiple implicit Eloquent bindings.
         *
         * @return bool
         */
        public function preventsScopedBindings()
        {
            return isset($this->action['scope_bindings']) && $this->action['scope_bindings'] === false;
        }
        /**
         * Specify that the route should not allow concurrent requests from the same session.
         *
         * @param  int|null  $lockSeconds
         * @param  int|null  $waitSeconds
         * @return $this
         */
        public function block($lockSeconds = 10, $waitSeconds = 10)
        {
            $this->lockSeconds = $lockSeconds;
            $this->waitSeconds = $waitSeconds;
            return $this;
        }
        /**
         * Specify that the route should allow concurrent requests from the same session.
         *
         * @return $this
         */
        public function withoutBlocking()
        {
            return $this->block(null, null);
        }
        /**
         * Get the maximum number of seconds the route's session lock should be held for.
         *
         * @return int|null
         */
        public function locksFor()
        {
            return $this->lockSeconds;
        }
        /**
         * Get the maximum number of seconds to wait while attempting to acquire a session lock.
         *
         * @return int|null
         */
        public function waitsFor()
        {
            return $this->waitSeconds;
        }
        /**
         * Add metadata to the route.
         *
         * @return $this
         */
        public function metadata(array $metadata)
        {
            $this->action['metadata'] = \Illuminate\Routing\RouteGroup::mergeMetadata($this->action['metadata'] ?? [], $metadata);
            return $this;
        }
        /**
         * Get metadata for the route.
         *
         * @param  string|null  $key
         * @param  mixed  $default
         * @return ($key is null ? array<array-key, mixed> : mixed)
         */
        public function getMetadata($key = null, $default = null)
        {
            $metadata = $this->action['metadata'] ?? [];
            return \is_null($key) ? $metadata : \Illuminate\Support\Arr::get($metadata, $key, $default);
        }
        /**
         * Set the metadata for the route, replacing any existing metadata.
         *
         * @return $this
         */
        public function setMetadata(array $metadata)
        {
            $this->action['metadata'] = $metadata;
            return $this;
        }
        /**
         * Get the dispatcher for the route's controller.
         *
         * @return \Illuminate\Routing\Contracts\ControllerDispatcher
         *
         * @throws \Illuminate\Contracts\Container\BindingResolutionException
         */
        public function controllerDispatcher()
        {
            if ($this->container->bound(\Illuminate\Routing\Contracts\ControllerDispatcher::class)) {
                return $this->container->make(\Illuminate\Routing\Contracts\ControllerDispatcher::class);
            }
            return new \Illuminate\Routing\ControllerDispatcher($this->container);
        }
        /**
         * Get the route validators for the instance.
         *
         * @return array
         */
        public static function getValidators()
        {
            // To match the route, we will use a chain of responsibility pattern with the
            // validator implementations. We will spin through each one making sure it
            // passes and then we will know if the route as a whole matches request.
            return static::$validators ?? static::$validators = [new \Illuminate\Routing\Matching\UriValidator(), new \Illuminate\Routing\Matching\MethodValidator(), new \Illuminate\Routing\Matching\SchemeValidator(), new \Illuminate\Routing\Matching\HostValidator()];
        }
        /**
         * Convert the route to a Symfony route.
         *
         * @return \Symfony\Component\Routing\Route
         */
        public function toSymfonyRoute()
        {
            return new \Symfony\Component\Routing\Route(\preg_replace('/\{(\w+?)\?\}/', '{$1}', $this->uri()), $this->getOptionalParameterNames(), $this->wheres, ['utf8' => true], $this->getDomain() ?: '', match (true) {
                $this->httpOnly() => ['http'],
                $this->secure() => ['https'],
                default => [],
            }, $this->methods);
        }
        /**
         * Get the optional parameter names for the route.
         *
         * @return array<string, null>
         */
        public function getOptionalParameterNames()
        {
            \preg_match_all('/\{(\w+?)\?\}/', $this->uri(), $matches);
            return isset($matches[1]) ? \array_fill_keys($matches[1], null) : [];
        }
        /**
         * Get the compiled version of the route.
         *
         * @return \Symfony\Component\Routing\CompiledRoute
         */
        public function getCompiled()
        {
            return $this->compiled;
        }
        /**
         * Set the router instance on the route.
         *
         * @return $this
         */
        public function setRouter(\Illuminate\Routing\Router $router)
        {
            $this->router = $router;
            return $this;
        }
        /**
         * Set the container instance on the route.
         *
         * @return $this
         */
        public function setContainer(\Illuminate\Container\Container $container)
        {
            $this->container = $container;
            return $this;
        }
        /**
         * Prepare the route instance for serialization.
         *
         * @return void
         *
         * @throws \LogicException
         */
        public function prepareForSerialization()
        {
            if ($this->action['uses'] instanceof \Closure) {
                $this->action['uses'] = \serialize(\Laravel\SerializableClosure\SerializableClosure::unsigned($this->action['uses']));
            }
            if (isset($this->action['missing']) && $this->action['missing'] instanceof \Closure) {
                $this->action['missing'] = \serialize(\Laravel\SerializableClosure\SerializableClosure::unsigned($this->action['missing']));
            }
            $this->compileRoute();
            unset($this->router, $this->container);
        }
        /**
         * Dynamically access route parameters.
         *
         * @param  string  $key
         * @return mixed
         */
        public function __get($key)
        {
            return $this->parameter($key);
        }
        private const __ELIDE_EMPTY_EXCLUSION_PLANS = array('ApplicationBenchmark\Branch' => array('__construct' => true), 'ApplicationBenchmark\Endpoint' => array('__call' => true, '__invoke' => true, 'callAction' => true, 'getMiddleware' => true, 'middleware' => true), 'ApplicationBenchmark\Graph' => array('__construct' => true, 'value' => true), 'ApplicationBenchmark\Hop' => array('__construct' => true, 'handle' => true), 'ApplicationBenchmark\Input' => array('__call' => true, '__callStatic' => true, '__clone' => true, '__construct' => true, '__get' => true, '__isset' => true, '__toString' => true, 'accepts' => true, 'acceptsAnyContentType' => true, 'acceptsHtml' => true, 'acceptsJson' => true, 'acceptsMarkdown' => true, 'ajax' => true, 'all' => true, 'allFiles' => true, 'anyFilled' => true, 'array' => true, 'attributes' => true, 'authorize' => true, 'bearerToken' => true, 'boolean' => true, 'capture' => true, 'clamp' => true, 'collect' => true, 'cookie' => true, 'create' => true, 'createFrom' => true, 'createFromBase' => true, 'createFromGlobals' => true, 'date' => true, 'dd' => true, 'decodedPath' => true, 'dump' => true, 'enableHttpMethodParameterOverride' => true, 'enum' => true, 'enums' => true, 'except' => true, 'exists' => true, 'expectsJson' => true, 'failOnUnknownFields' => true, 'file' => true, 'filled' => true, 'filterPrecognitiveRules' => true, 'fingerprint' => true, 'flash' => true, 'flashExcept' => true, 'flashOnly' => true, 'float' => true, 'fluent' => true, 'flush' => true, 'flushMacros' => true, 'flushState' => true, 'format' => true, 'fullUrl' => true, 'fullUrlIs' => true, 'fullUrlWithQuery' => true, 'fullUrlWithoutQuery' => true, 'get' => true, 'getAllowedHttpMethodOverride' => true, 'getBasePath' => true, 'getBaseUrl' => true, 'getCharsets' => true, 'getClientIp' => true, 'getClientIps' => true, 'getContent' => true, 'getContentTypeFormat' => true, 'getDefaultLocale' => true, 'getETags' => true, 'getEncodings' => true, 'getFormat' => true, 'getHost' => true, 'getHttpHost' => true, 'getHttpMethodParameterOverride' => true, 'getLanguages' => true, 'getLocale' => true, 'getMethod' => true, 'getMimeType' => true, 'getMimeTypes' => true, 'getPassword' => true, 'getPathInfo' => true, 'getPayload' => true, 'getPort' => true, 'getPreferredFormat' => true, 'getPreferredLanguage' => true, 'getProtocolVersion' => true, 'getQueryString' => true, 'getRealMethod' => true, 'getRelativeUriForPath' => true, 'getRequestFormat' => true, 'getRequestUri' => true, 'getRouteResolver' => true, 'getScheme' => true, 'getSchemeAndHttpHost' => true, 'getScriptName' => true, 'getStructuredSuffixFormat' => true, 'getTrustedHeaderSet' => true, 'getTrustedHosts' => true, 'getTrustedProxies' => true, 'getUri' => true, 'getUriForPath' => true, 'getUser' => true, 'getUserInfo' => true, 'getUserResolver' => true, 'has' => true, 'hasAny' => true, 'hasCookie' => true, 'hasFile' => true, 'hasHeader' => true, 'hasMacro' => true, 'hasPreviousSession' => true, 'header' => true, 'host' => true, 'httpHost' => true, 'image' => true, 'initialize' => true, 'input' => true, 'instance' => true, 'integer' => true, 'interval' => true, 'ip' => true, 'ips' => true, 'is' => true, 'isAttemptingPrecognition' => true, 'isFromTrustedProxy' => true, 'isJson' => true, 'isMethod' => true, 'isMethodCacheable' => true, 'isMethodIdempotent' => true, 'isMethodSafe' => true, 'isNoCache' => true, 'isNotFilled' => true, 'isPrecognitive' => true, 'isSecure' => true, 'isXmlHttpRequest' => true, 'json' => true, 'keys' => true, 'macro' => true, 'matchesType' => true, 'merge' => true, 'mergeIfMissing' => true, 'messages' => true, 'method' => true, 'missing' => true, 'mixin' => true, 'model' => true, 'modelOrFail' => true, 'models' => true, 'normalizeQueryString' => true, 'offsetExists' => true, 'offsetGet' => true, 'offsetSet' => true, 'offsetUnset' => true, 'old' => true, 'only' => true, 'overrideGlobals' => true, 'path' => true, 'pjax' => true, 'post' => true, 'preferSafeContent' => true, 'prefers' => true, 'prefetch' => true, 'query' => true, 'replace' => true, 'root' => true, 'route' => true, 'routeIs' => true, 'rules' => true, 'safe' => true, 'schemeAndHttpHost' => true, 'secure' => true, 'segment' => true, 'segments' => true, 'server' => true, 'session' => true, 'setAllowedHttpMethodOverride' => true, 'setContainer' => true, 'setDefaultLocale' => true, 'setDefaultRequestLocale' => true, 'setFactory' => true, 'setFormat' => true, 'setJson' => true, 'setLaravelSession' => true, 'setLocale' => true, 'setMethod' => true, 'setRedirector' => true, 'setRequestFormat' => true, 'setRequestLocale' => true, 'setRouteResolver' => true, 'setSession' => true, 'setSessionFactory' => true, 'setTrustedHosts' => true, 'setTrustedProxies' => true, 'setUserResolver' => true, 'setValidator' => true, 'str' => true, 'string' => true, 'toArray' => true, 'ulid' => true, 'unless' => true, 'uri' => true, 'url' => true, 'user' => true, 'userAgent' => true, 'uuid' => true, 'validateResolved' => true, 'validated' => true, 'validationData' => true, 'wantsJson' => true, 'wantsMarkdown' => true, 'when' => true, 'whenEnum' => true, 'whenFilled' => true, 'whenHas' => true, 'whenMissing' => true), 'ApplicationBenchmark\Job' => array('__construct' => true, 'handle' => true), 'ApplicationBenchmark\Leaf' => array('value' => true), 'ApplicationBenchmark\Listener' => array('__construct' => true, 'handle' => true), 'ApplicationBenchmark\NestedGraph' => array('__construct' => true), 'ApplicationBenchmark\Payload' => array('__construct' => true), 'ApplicationBenchmark\Scope' => array('__construct' => true));
        private const __ELIDE_EMPTY_EXCLUSION_DEFINITIONS = array('ApplicationBenchmark\Branch' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Endpoint' => array('project' => 'app/Workload.php', 'parent' => 'Illuminate\Routing\Controller', 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Routing\Controller' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Controller.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'ApplicationBenchmark\Graph' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Hop' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Input' => array('project' => 'app/Workload.php', 'parent' => 'Illuminate\Foundation\Http\FormRequest', 'traits' => array(), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Validation\ValidatesWhenResolved', 3 => 'Stringable'), 'instantiable' => true), 'ArrayAccess' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Validation\ValidatesWhenResolved' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Validation/ValidatesWhenResolved.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Foundation\Http\Concerns\InteractsWithModels' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Concerns/InteractsWithModels.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Foundation\Http\FormRequest' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/FormRequest.php', 'parent' => 'Illuminate\Http\Request', 'traits' => array(0 => 'Illuminate\Foundation\Http\Concerns\InteractsWithModels', 1 => 'Illuminate\Validation\ValidatesWhenResolvedTrait'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Validation\ValidatesWhenResolved', 3 => 'Stringable'), 'instantiable' => true), 'Illuminate\Http\Concerns\CanBePrecognitive' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/CanBePrecognitive.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithContentTypes' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithContentTypes.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithFlashData' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithFlashData.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithInput' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithInput.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Dumpable', 1 => 'Illuminate\Support\Traits\InteractsWithData'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Request' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Request.php', 'parent' => 'Symfony\Component\HttpFoundation\Request', 'traits' => array(0 => 'Illuminate\Http\Concerns\CanBePrecognitive', 1 => 'Illuminate\Http\Concerns\InteractsWithContentTypes', 2 => 'Illuminate\Http\Concerns\InteractsWithFlashData', 3 => 'Illuminate\Http\Concerns\InteractsWithInput', 4 => 'Illuminate\Support\Traits\Conditionable', 5 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Stringable'), 'instantiable' => true), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Dumpable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/Dumpable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\InteractsWithData' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/InteractsWithData.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Validation\ValidatesWhenResolvedTrait' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidatesWhenResolvedTrait.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Symfony\Component\HttpFoundation\Request' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/symfony/http-foundation/Request.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Stringable'), 'instantiable' => true), 'ApplicationBenchmark\Job' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Leaf' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'ApplicationBenchmark\Port'), 'instantiable' => true), 'ApplicationBenchmark\Port' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'ApplicationBenchmark\Listener' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\NestedGraph' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Payload' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'ApplicationBenchmark\Scope' => array('project' => 'app/Workload.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Countable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/CanBeEscapedWhenCastToString.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\Jsonable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Jsonable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Collection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Collection.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\EnumeratesValues', 1 => 'Illuminate\Support\Traits\Macroable', 2 => 'Illuminate\Support\Traits\TransformsToResourceCollection'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Countable', 2 => 'Illuminate\Contracts\Support\Arrayable', 3 => 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString', 4 => 'Illuminate\Contracts\Support\Jsonable', 5 => 'Illuminate\Support\Enumerable', 6 => 'IteratorAggregate', 7 => 'JsonSerializable', 8 => 'Stringable', 9 => 'Traversable'), 'instantiable' => true), 'Illuminate\Support\Enumerable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Enumerable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Countable', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Support\Jsonable', 3 => 'IteratorAggregate', 4 => 'JsonSerializable', 5 => 'Stringable', 6 => 'Traversable'), 'instantiable' => false), 'Illuminate\Support\Traits\EnumeratesValues' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Conditionable'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\TransformsToResourceCollection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/TransformsToResourceCollection.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'IteratorAggregate' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array(0 => 'Traversable')), 'JsonSerializable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Traversable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Support\Arr' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Routing\Attributes\Controllers\WithoutMiddleware' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Attributes/Controllers/WithoutMiddleware.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Routing\RouteAction' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/RouteAction.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Str' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Str.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true));
        private static array $__elideEmptyExclusionDefinitions = [];
    }
}
