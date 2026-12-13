<?php

declare(strict_types=1);

namespace Elide\Compiler;

use LogicException;
use ReflectionClass;

/** Methods whose work a flat-list shortcut elides must match their SDK recipes. */
final class RouterMiddlewareProtocol
{
    public static function verify(): void
    {
        foreach ([
            'Illuminate\\Support' => ['is_null', 'is_scalar', 'array_values', 'array_keys', 'array_map', 'array_combine', 'is_array'],
            'Illuminate\\Support\\Traits' => ['func_num_args', 'is_scalar', 'is_null'],
            'Illuminate\\Routing' => ['array_pad', 'explode', 'is_null'],
        ] as $namespace => $helpers) {
            foreach ($helpers as $helper) {
                if (function_exists($namespace.'\\'.$helper)) {
                    throw new LogicException('Flat middleware requires stock dependency-helper namespaces: '.$namespace.'\\'.$helper);
                }
            }
        }
        $collection = 'Illuminate\\Support\\Collection';
        $arr = 'Illuminate\\Support\\Arr';
        $reflection = new ReflectionClass($collection);
        $values = 'Illuminate\\Support\\Traits\\EnumeratesValues';
        if (! trait_exists($values, false)
            || $reflection->getMethod('getArrayableItems')->getFileName() !== (new ReflectionClass($values))->getFileName()) {
            throw new LogicException('Flat middleware requires native collection helper ownership.');
        }
        $items = $reflection->getProperty('items');
        if ($reflection->hasMethod('__destruct')
            || $items->getHooks() !== []) {
            throw new LogicException('Flat middleware requires ordinary collection storage and destruction.');
        }
        // Both SDK variants construct the same new collection from a plain array.
        $factory = $reflection->hasMethod('newInstance') ? '$this->newInstance' : 'new static';
        $recipes = [
            [$collection, '__construct', 'public function __construct($items = []) { $this->items = $this->getArrayableItems($items); }'],
            [$collection, 'map', 'public function map(callable $callback) { return '.$factory.'(\\Illuminate\\Support\\Arr::map($this->items, $callback)); }'],
            [$collection, 'flatten', 'public function flatten($depth = INF) { return '.$factory.'(\\Illuminate\\Support\\Arr::flatten($this->items, $depth)); }'],
            [$collection, 'values', 'public function values() { return '.$factory.'(array_values($this->items)); }'],
            [$collection, 'getArrayableItems', 'protected function getArrayableItems($items) { return is_null($items) || is_scalar($items) || $items instanceof \\UnitEnum ? \\Illuminate\\Support\\Arr::wrap($items) : \\Illuminate\\Support\\Arr::from($items); }'],
            [$collection, 'when', <<<'PHP'
public function when($value = null, ?callable $callback = null, ?callable $default = null) {
    $value = $value instanceof \Closure ? $value($this) : $value;
    if (func_num_args() === 0) { return new \Illuminate\Support\HigherOrderWhenProxy($this); }
    if (func_num_args() === 1) { return (new \Illuminate\Support\HigherOrderWhenProxy($this))->condition($value); }
    if ($value) { return $callback($this, $value) ?? $this; }
    elseif ($default) { return $default($this, $value) ?? $this; }
    return $this;
}
PHP],
            [$arr, 'map', <<<'PHP'
public static function map(array $array, callable $callback) {
    $keys = array_keys($array);
    try { $items = array_map($callback, $array, $keys); }
    catch (\ArgumentCountError) { $items = array_map($callback, $array); }
    return array_combine($keys, $items);
}
PHP],
            [$arr, 'flatten', <<<'PHP'
public static function flatten($array, $depth = INF) {
    $result = [];
    foreach ($array as $item) {
        $item = $item instanceof \Illuminate\Support\Enumerable ? $item->all() : $item;
        if (! is_array($item)) { $result[] = $item; }
        else {
            $values = $depth === 1 ? array_values($item) : static::flatten($item, $depth - 1);
            foreach ($values as $value) { $result[] = $value; }
        }
    }
    return $result;
}
PHP],
            [$arr, 'from', <<<'PHP'
public static function from($items) {
    return match (true) {
        is_array($items) => $items,
        $items instanceof \Illuminate\Support\Enumerable => $items->all(),
        $items instanceof \Illuminate\Contracts\Support\Arrayable => $items->toArray(),
        $items instanceof \WeakMap => iterator_to_array($items, false),
        $items instanceof \Traversable => iterator_to_array($items),
        $items instanceof \Illuminate\Contracts\Support\Jsonable => json_decode($items->toJson(), true),
        $items instanceof \JsonSerializable => (array) $items->jsonSerialize(),
        is_object($items) => (array) $items,
        default => throw new \InvalidArgumentException('Items cannot be represented by a scalar value.'),
    };
}
PHP],
            ['Illuminate\\Routing\\MiddlewareNameResolver', 'resolve', <<<'PHP'
public static function resolve($name, $map, $middlewareGroups) {
    if ($name instanceof \Closure) { return $name; }
    if (isset($map[$name]) && $map[$name] instanceof \Closure) { return $map[$name]; }
    if (isset($middlewareGroups[$name])) { return static::parseMiddlewareGroup($name, $map, $middlewareGroups); }
    [$name, $parameters] = array_pad(explode(':', $name, 2), 2, null);
    return ($map[$name] ?? $name).(! is_null($parameters) ? ':'.$parameters : '');
}
PHP],
        ];
        if ($reflection->hasMethod('newInstance')) {
            $recipes[] = [$collection, 'newInstance', 'protected function newInstance($items = []) { return new static($items); }'];
        }
        foreach ($recipes as [$class, $method, $source]) {
            if (! method_exists($class, $method)) {
                throw new LogicException('Unsupported flat middleware dependency: '.$class.'::'.$method.' is unavailable.');
            }
            $variants = [$source];
            if ($class === $arr && $method === 'flatten') {
                // Map supplied only arrays containing strings, never Collection or Enumerable values.
                $variants[] = str_replace('instanceof \\Illuminate\\Support\\Enumerable', 'instanceof \\Illuminate\\Support\\Collection', $source);
            }
            if (! NativeMethod::matches(NativeMethod::read($class, $method), ...$variants)) {
                throw new LogicException('Unsupported flat middleware dependency: '.$class.'::'.$method);
            }
        }
    }
}
