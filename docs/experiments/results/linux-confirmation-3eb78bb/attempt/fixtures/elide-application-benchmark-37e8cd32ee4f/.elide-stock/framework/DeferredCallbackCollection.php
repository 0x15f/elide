<?php

namespace Illuminate\Support\Defer;

use ArrayAccess;
use Closure;
use Countable;
use Illuminate\Support\Collection;

class DeferredCallbackCollection implements ArrayAccess, Countable
{
    /**
     * All of the deferred callbacks.
     */
    protected array $callbacks = [];

    /**
     * Get the first callback in the collection.
     *
     * @return callable
     */
    public function first()
    {
        return array_values($this->callbacks)[0];
    }

    /**
     * Invoke the deferred callbacks.
     */
    public function invoke(): void
    {
        $this->invokeWhen(fn () => true);
    }

    /**
     * Invoke the deferred callbacks if the given truth test evaluates to true.
     */
    public function invokeWhen(?Closure $when = null): void
    {
        $when ??= fn () => true;

        $this->forgetDuplicates();

        foreach ($this->callbacks as $index => $callback) {
            if ($when($callback)) {
                rescue($callback);
            }

            unset($this->callbacks[$index]);
        }

        if (! empty($this->callbacks)) {
            $this->invokeWhen($when);
        }
    }

    /**
     * Remove any deferred callbacks with the given name.
     */
    public function forget(string $name): void
    {
        $this->callbacks = (new Collection($this->callbacks))
            ->reject(fn ($callback) => $callback->name === $name)
            ->values()
            ->all();
    }

    /**
     * Remove any duplicate callbacks.
     *
     * @return $this
     */
    protected function forgetDuplicates(): static
    {
        static $__elideDrained = false, $__elideDeferReady, $__elideDeferDefinitions = array ( 'ArrayAccess' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Countable' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Illuminate\\Contracts\\Support\\Arrayable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Contracts\\Support\\CanBeEscapedWhenCastToString' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/CanBeEscapedWhenCastToString.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Contracts\\Support\\Jsonable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Jsonable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Support\\Collection' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Collection.php', 'parent' => NULL, 'traits' => array ( 0 => 'Illuminate\\Support\\Traits\\EnumeratesValues', 1 => 'Illuminate\\Support\\Traits\\Macroable', 2 => 'Illuminate\\Support\\Traits\\TransformsToResourceCollection', ), 'interfaces' => array ( 0 => 'ArrayAccess', 1 => 'Countable', 2 => 'Illuminate\\Contracts\\Support\\Arrayable', 3 => 'Illuminate\\Contracts\\Support\\CanBeEscapedWhenCastToString', 4 => 'Illuminate\\Contracts\\Support\\Jsonable', 5 => 'Illuminate\\Support\\Enumerable', 6 => 'IteratorAggregate', 7 => 'JsonSerializable', 8 => 'Stringable', 9 => 'Traversable', ), 'instantiable' => true, ), 'Illuminate\\Support\\Enumerable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Enumerable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( 0 => 'Countable', 1 => 'Illuminate\\Contracts\\Support\\Arrayable', 2 => 'Illuminate\\Contracts\\Support\\Jsonable', 3 => 'IteratorAggregate', 4 => 'JsonSerializable', 5 => 'Stringable', 6 => 'Traversable', ), 'instantiable' => false, ), 'Illuminate\\Support\\Traits\\Conditionable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Support\\Traits\\EnumeratesValues' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php', 'parent' => NULL, 'traits' => array ( 0 => 'Illuminate\\Support\\Traits\\Conditionable', ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Support\\Traits\\Macroable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Support\\Traits\\TransformsToResourceCollection' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/TransformsToResourceCollection.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'IteratorAggregate' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( 0 => 'Traversable', ), ), 'JsonSerializable' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Stringable' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Traversable' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Illuminate\\Support\\Arr' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array ( 0 => 'Illuminate\\Support\\Traits\\Macroable', ), 'interfaces' => array ( ), 'instantiable' => true, ), ); if ($__elideDrained && $this::class === self::class && isset($this->callbacks) && $this->callbacks === [] && ($__elideDeferReady ??= (\class_exists('Illuminate\\Support\\Collection', false) && \class_exists('Illuminate\\Support\\Arr', false) ? \Elide\Runtime\DefinitionPlan::accepts('Illuminate\\Support\\Collection', $__elideDeferDefinitions) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\\Support\\Arr', $__elideDeferDefinitions) && \function_exists('is_array') && (new \ReflectionFunction('is_array'))->isInternal() && \function_exists('is_null') && (new \ReflectionFunction('is_null'))->isInternal() && \function_exists('array_reverse') && (new \ReflectionFunction('array_reverse'))->isInternal() && \function_exists('array_values') && (new \ReflectionFunction('array_values'))->isInternal() && \function_exists('array_filter') && (new \ReflectionFunction('array_filter'))->isInternal() && \function_exists('is_null') && (new \ReflectionFunction('is_null'))->isInternal() && \function_exists('is_scalar') && (new \ReflectionFunction('is_scalar'))->isInternal() && \function_exists('is_string') && (new \ReflectionFunction('is_string'))->isInternal() && \function_exists('is_callable') && (new \ReflectionFunction('is_callable'))->isInternal() : null)) === true && ! \defined('Illuminate\\Support\\ARRAY_FILTER_USE_BOTH') && ! \function_exists('Illuminate\\Support\\is_array') && ! \function_exists('Illuminate\\Support\\is_null') && ! \function_exists('Illuminate\\Support\\array_reverse') && ! \function_exists('Illuminate\\Support\\array_values') && ! \function_exists('Illuminate\\Support\\array_filter') && ! \function_exists('Illuminate\\Support\\Traits\\is_null') && ! \function_exists('Illuminate\\Support\\Traits\\is_scalar') && ! \function_exists('Illuminate\\Support\\Traits\\is_string') && ! \function_exists('Illuminate\\Support\\Traits\\is_callable')) { $this->callbacks = []; return $this; } $this->callbacks = (new Collection($this->callbacks))
            ->reverse()
            ->unique(fn ($c) => $c->name)
            ->reverse()
            ->values()
            ->all();

        if ($this::class === self::class) { $__elideDrained = true; } return $this;
    }

    /**
     * Determine if the collection has a callback with the given key.
     */
    public function offsetExists(mixed $offset): bool
    {
        $this->forgetDuplicates();

        return isset($this->callbacks[$offset]);
    }

    /**
     * Get the callback with the given key.
     */
    public function offsetGet(mixed $offset): mixed
    {
        $this->forgetDuplicates();

        return $this->callbacks[$offset];
    }

    /**
     * Set the callback with the given key.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (is_null($offset)) {
            $this->callbacks[] = $value;
        } else {
            $this->callbacks[$offset] = $value;
        }
    }

    /**
     * Remove the callback with the given key from the collection.
     */
    public function offsetUnset(mixed $offset): void
    {
        $this->forgetDuplicates();

        unset($this->callbacks[$offset]);
    }

    /**
     * Determine how many callbacks are in the collection.
     */
    public function count(): int
    {
        $this->forgetDuplicates();

        return count($this->callbacks);
    }
}
