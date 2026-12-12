<?php

declare(strict_types=1);

namespace Elide\Compiler;

/** Narrow reviewed native protocol; unsupported SDK variants remain native. */
final class LiveInstanceProtocol
{
    public const METHODS = [
        'Illuminate\\Container\\Container' => [
            'make' => '/**
 * Resolve the given type from the container.
 *
 * @template TClass of object
 *
 * @param  string|class-string<TClass>  $abstract
 * @return ($abstract is class-string<TClass> ? TClass : mixed)
 *
 * @throws \\Illuminate\\Contracts\\Container\\BindingResolutionException
 */
public function make($abstract, array $parameters = [])
{
    return $this->resolve($abstract, $parameters);
}',
            'resolve' => '/**
 * Resolve the given type from the container.
 *
 * @template TClass of object
 *
 * @param  string|class-string<TClass>|callable  $abstract
 * @param  array  $parameters
 * @param  bool  $raiseEvents
 * @return ($abstract is class-string<TClass> ? TClass : mixed)
 *
 * @throws \\Illuminate\\Contracts\\Container\\BindingResolutionException
 * @throws \\Illuminate\\Contracts\\Container\\CircularDependencyException
 */
protected function resolve($abstract, $parameters = [], $raiseEvents = true)
{
    $abstract = $this->getAlias($abstract);
    // First we\'ll fire any event handlers which handle the "before" resolving of
    // specific types. This gives some hooks the chance to add various extends
    // calls to change the resolution of objects that they\'re interested in.
    if ($raiseEvents) {
        $this->fireBeforeResolvingCallbacks($abstract, $parameters);
    }
    $concrete = $this->getContextualConcrete($abstract);
    $needsContextualBuild = !empty($parameters) || !is_null($concrete);
    // If an instance of the type is currently being managed as a singleton we\'ll
    // just return an existing instance instead of instantiating new instances
    // so the developer can keep using the same objects instance every time.
    if (isset($this->instances[$abstract]) && !$needsContextualBuild) {
        return $this->instances[$abstract];
    }
    $this->with[] = $parameters;
    $concrete ??= $this->getConcrete($abstract);
    // We\'re ready to instantiate an instance of the concrete type registered for
    // the binding. This will instantiate the types, as well as resolve any of
    // its "nested" dependencies recursively until all have gotten resolved.
    $object = $this->isBuildable($concrete, $abstract) ? $this->build($concrete) : $this->make($concrete);
    // If we defined any extenders for this type, we\'ll need to spin through them
    // and apply them to the object being built. This allows for the extension
    // of services, such as changing configuration or decorating the object.
    foreach ($this->getExtenders($abstract) as $extender) {
        $object = $extender($object, $this);
    }
    // If the requested type is registered as a singleton we\'ll want to cache off
    // the instances in "memory" so we can return it later without creating an
    // entirely new instance of an object on each subsequent request for it.
    if ($this->isShared($abstract) && !$needsContextualBuild) {
        $this->instances[$abstract] = $object;
    }
    if ($raiseEvents) {
        $this->fireResolvingCallbacks($abstract, $object);
    }
    // Before returning, we will also set the resolved flag to "true" and pop off
    // the parameter overrides for this build. After those two things are done
    // we will be ready to return back the fully constructed class instance.
    if (!$needsContextualBuild) {
        $this->resolved[$abstract] = true;
    }
    array_pop($this->with);
    return $object;
}',
            'getAlias' => '/**
 * Get the alias for an abstract if available.
 *
 * @param  string  $abstract
 * @return string
 *
 * @throws \\LogicException
 */
public function getAlias($abstract)
{
    $seen = [];
    while (isset($this->aliases[$abstract])) {
        if (isset($seen[$abstract])) {
            throw new \\LogicException("Circular alias reference for [{$abstract}].");
        }
        $seen[$abstract] = true;
        $abstract = $this->aliases[$abstract];
    }
    return $abstract;
}',
            'fireBeforeResolvingCallbacks' => '/**
 * Fire all of the before resolving callbacks.
 *
 * @param  string  $abstract
 * @param  array  $parameters
 * @return void
 */
protected function fireBeforeResolvingCallbacks($abstract, $parameters = [])
{
    $this->fireBeforeCallbackArray($abstract, $parameters, $this->globalBeforeResolvingCallbacks);
    foreach ($this->beforeResolvingCallbacks as $type => $callbacks) {
        if ($type === $abstract || is_subclass_of($abstract, $type)) {
            $this->fireBeforeCallbackArray($abstract, $parameters, $callbacks);
        }
    }
}',
            'fireBeforeCallbackArray' => '/**
 * Fire an array of callbacks with an object.
 *
 * @param  string  $abstract
 * @param  array  $parameters
 * @return void
 */
protected function fireBeforeCallbackArray($abstract, $parameters, array $callbacks)
{
    foreach ($callbacks as $callback) {
        $callback($abstract, $parameters, $this);
    }
}',
            'getContextualConcrete' => '/**
 * Get the contextual concrete binding for the given abstract.
 *
 * @param  string|callable  $abstract
 * @return \\Closure|string|array|null
 */
protected function getContextualConcrete($abstract)
{
    if ($this->contextual === []) {
        return null;
    }
    if (!is_null($binding = $this->findInContextualBindings($abstract))) {
        return $binding;
    }
    // Next we need to see if a contextual binding might be bound under an alias of the
    // given abstract type. So, we will need to check if any aliases exist with this
    // type and then spin through them and check for contextual bindings on these.
    if (empty($this->abstractAliases[$abstract])) {
        return;
    }
    foreach ($this->abstractAliases[$abstract] as $alias) {
        if (!is_null($binding = $this->findInContextualBindings($alias))) {
            return $binding;
        }
    }
}',
            'findInContextualBindings' => '/**
 * Find the concrete binding for the given abstract in the contextual binding array.
 *
 * @param  string|callable  $abstract
 * @return \\Closure|string|null
 */
protected function findInContextualBindings($abstract)
{
    return $this->contextual[end($this->buildStack)][$abstract] ?? null;
}',
        ],
        'Illuminate\\Foundation\\Application' => [
            'make' => '/**
 * Resolve the given type from the container.
 *
 * @template TClass of object
 *
 * @param  string|class-string<TClass>  $abstract
 * @return ($abstract is class-string<TClass> ? TClass : mixed)
 *
 * @throws \\Illuminate\\Contracts\\Container\\BindingResolutionException
 */
public function make($abstract, array $parameters = [])
{
    $this->loadDeferredProviderIfNeeded($abstract = $this->getAlias($abstract));
    return parent::make($abstract, $parameters);
}',
            'resolve' => '/**
 * Resolve the given type from the container.
 *
 * @template TClass of object
 *
 * @param  string|class-string<TClass>|callable  $abstract
 * @param  array  $parameters
 * @param  bool  $raiseEvents
 * @return ($abstract is class-string<TClass> ? TClass : mixed)
 *
 * @throws \\Illuminate\\Contracts\\Container\\BindingResolutionException
 * @throws \\Illuminate\\Contracts\\Container\\CircularDependencyException
 */
protected function resolve($abstract, $parameters = [], $raiseEvents = true)
{
    $this->loadDeferredProviderIfNeeded($abstract = $this->getAlias($abstract));
    return parent::resolve($abstract, $parameters, $raiseEvents);
}',
            'loadDeferredProviderIfNeeded' => '/**
 * Load the deferred provider if the given type is a deferred service and the instance has not been loaded.
 *
 * @param  string  $abstract
 * @return void
 */
protected function loadDeferredProviderIfNeeded($abstract)
{
    if ($this->isDeferredService($abstract) && !isset($this->instances[$abstract])) {
        $this->loadDeferredProvider($abstract);
    }
}',
            'isDeferredService' => '/**
 * Determine if the given service is a deferred service.
 *
 * @param  string  $service
 * @return bool
 */
public function isDeferredService($service)
{
    return isset($this->deferredServices[$service]);
}',
        ],
    ];

    public const LEGACY_METHODS = [
        'resolve' => [
            0 => '/**
 * Resolve the given type from the container.
 *
 * @template TClass of object
 *
 * @param  string|class-string<TClass>|callable  $abstract
 * @param  array  $parameters
 * @param  bool  $raiseEvents
 * @return ($abstract is class-string<TClass> ? TClass : mixed)
 *
 * @throws \\Illuminate\\Contracts\\Container\\BindingResolutionException
 * @throws \\Illuminate\\Contracts\\Container\\CircularDependencyException
 */
protected function resolve($abstract, $parameters = [], $raiseEvents = true)
{
    $abstract = $this->getAlias($abstract);
    // First we\'ll fire any event handlers which handle the "before" resolving of
    // specific types. This gives some hooks the chance to add various extends
    // calls to change the resolution of objects that they\'re interested in.
    if ($raiseEvents) {
        $this->fireBeforeResolvingCallbacks($abstract, $parameters);
    }
    $concrete = $this->getContextualConcrete($abstract);
    $needsContextualBuild = !empty($parameters) || !is_null($concrete);
    // If an instance of the type is currently being managed as a singleton we\'ll
    // just return an existing instance instead of instantiating new instances
    // so the developer can keep using the same objects instance every time.
    if (isset($this->instances[$abstract]) && !$needsContextualBuild) {
        return $this->instances[$abstract];
    }
    $this->with[] = $parameters;
    if (is_null($concrete)) {
        $concrete = $this->getConcrete($abstract);
    }
    // We\'re ready to instantiate an instance of the concrete type registered for
    // the binding. This will instantiate the types, as well as resolve any of
    // its "nested" dependencies recursively until all have gotten resolved.
    $object = $this->isBuildable($concrete, $abstract) ? $this->build($concrete) : $this->make($concrete);
    // If we defined any extenders for this type, we\'ll need to spin through them
    // and apply them to the object being built. This allows for the extension
    // of services, such as changing configuration or decorating the object.
    foreach ($this->getExtenders($abstract) as $extender) {
        $object = $extender($object, $this);
    }
    // If the requested type is registered as a singleton we\'ll want to cache off
    // the instances in "memory" so we can return it later without creating an
    // entirely new instance of an object on each subsequent request for it.
    if ($this->isShared($abstract) && !$needsContextualBuild) {
        $this->instances[$abstract] = $object;
    }
    if ($raiseEvents) {
        $this->fireResolvingCallbacks($abstract, $object);
    }
    // Before returning, we will also set the resolved flag to "true" and pop off
    // the parameter overrides for this build. After those two things are done
    // we will be ready to return back the fully constructed class instance.
    if (!$needsContextualBuild) {
        $this->resolved[$abstract] = true;
    }
    array_pop($this->with);
    return $object;
}',
        ],
        'getAlias' => [
            0 => '/**
 * Get the alias for an abstract if available.
 *
 * @param  string  $abstract
 * @return string
 */
public function getAlias($abstract)
{
    return isset($this->aliases[$abstract]) ? $this->getAlias($this->aliases[$abstract]) : $abstract;
}',
        ],
        'getContextualConcrete' => [
            0 => '/**
 * Get the contextual concrete binding for the given abstract.
 *
 * @param  string|callable  $abstract
 * @return \\Closure|string|array|null
 */
protected function getContextualConcrete($abstract)
{
    if (!is_null($binding = $this->findInContextualBindings($abstract))) {
        return $binding;
    }
    // Next we need to see if a contextual binding might be bound under an alias of the
    // given abstract type. So, we will need to check if any aliases exist with this
    // type and then spin through them and check for contextual bindings on these.
    if (empty($this->abstractAliases[$abstract])) {
        return;
    }
    foreach ($this->abstractAliases[$abstract] as $alias) {
        if (!is_null($binding = $this->findInContextualBindings($alias))) {
            return $binding;
        }
    }
}',
        ],
    ];
}
