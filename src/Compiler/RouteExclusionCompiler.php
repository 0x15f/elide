<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Diagnostic;
use Elide\Source\Definition;
use Elide\Source\Metadata;
use Elide\Source\StableClass;
use Elide\Source\Syntax;
use LogicException;
use PhpParser\Node\Stmt\Class_;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;

/** Only immutable, entirely attribute-free controller metadata is specialized. */
final class RouteExclusionCompiler
{
    public array $diagnostics = [];

    public function compile(array $classes, string $root, bool $stockHelpers = false): array
    {
        $empty = ['files' => [], 'map' => []];
        if (! $stockHelpers) {
            return $empty;
        }
        try {
            self::verify();
            $plans = [];
            $definitions = [];
            foreach (array_unique($classes) as $name) {
                if (! class_exists($name)) {
                    continue;
                }
                $class = new ReflectionClass($name);
                if ($class->isInternal() || ! StableClass::supports($class)) {
                    continue;
                }
                $current = $class;
                do {
                    if ($current->getAttributes() !== []) {
                        continue 2;
                    }
                } while ($current = $current->getParentClass());
                foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                    if ($method->getAttributes() === []) {
                        $plans[$class->getName()][$method->getName()] = true;
                    }
                }
                if (isset($plans[$class->getName()])) {
                    $definitions += Definition::of($class, $root);
                    Metadata::useClass($class);
                }
            }
            if ($plans === []) {
                return $empty;
            }
            ksort($plans);
            foreach ($plans as &$methods) {
                ksort($methods);
            }
            unset($methods);
            foreach (self::DEPENDENCIES as $name) {
                $class = new ReflectionClass($name);
                $definitions += Definition::of($class, $root);
                Metadata::useClass($class);
            }
            $route = 'Illuminate\\Routing\\Route';
            $framework = new FrameworkClass($route, $root, 'framework/Route.php', true);
            $method = $framework->declaration->getMethod('attributeProvidedControllerMiddlewareExclusions');
            if ($method === null || ! NativeMethod::matches($method, self::PROTOCOL)) {
                throw new LogicException('Installed controller exclusion protocol is unsupported.');
            }
            $reflection = new ReflectionClass($route);
            foreach (['__ELIDE_EMPTY_EXCLUSION_PLANS', '__ELIDE_EMPTY_EXCLUSION_DEFINITIONS', '__elideEmptyExclusionDefinitions'] as $name) {
                if ($reflection->hasProperty($name) || $reflection->hasConstant($name)) {
                    throw new LogicException('Controller exclusion metadata name conflicts with the SDK.');
                }
            }
            $guard = 'isset(self::__ELIDE_EMPTY_EXCLUSION_PLANS[$class][$method])'
                .' && \\class_exists($class, false) && \\class_exists(\\Elide\\Runtime\\DefinitionPlan::class, false)';
            foreach (self::DEPENDENCIES as $dependency) {
                $guard .= ' && \\class_exists('.var_export($dependency, true).', false)';
            }
            foreach (self::HELPERS as $helper) {
                $guard .= ' && ! \\function_exists('.var_export($helper, true).')';
            }
            foreach ([...self::DEPENDENCIES, null] as $dependency) {
                $key = $dependency === null ? '$class' : var_export($dependency, true);
                $guard .= ' && (self::$__elideEmptyExclusionDefinitions['.$key.'] ??= \\Elide\\Runtime\\DefinitionPlan::accepts('.$key.', self::__ELIDE_EMPTY_EXCLUSION_DEFINITIONS))';
            }
            $prefix = GeneratedSyntax::method('private function guard() { if ('.$guard.') { return []; } }');
            $method->stmts = [...$prefix->stmts, ...$method->stmts];
            $action = self::simpleAction($framework, $root, $definitions);
            $declarations = (new ParserFactory)->createForNewestSupportedVersion()->parse('<?php class Metadata { private const __ELIDE_EMPTY_EXCLUSION_PLANS = '.var_export($plans, true).'; private const __ELIDE_EMPTY_EXCLUSION_DEFINITIONS = '.var_export($definitions, true).'; private static array $__elideEmptyExclusionDefinitions = []; }');
            $metadata = $declarations[0] ?? null;
            if (! $metadata instanceof Class_) {
                throw new LogicException('Controller exclusion metadata declarations are invalid.');
            }
            $framework->declaration->stmts = [...$framework->declaration->stmts, ...$metadata->stmts];
            Metadata::useClass($reflection);
            $this->diagnostics[] = new Diagnostic('routes', 'compiled', 'controller-exclusion-attributes', 'Entirely attribute-free controller metadata skips warm empty reflection/collection work; cold dependencies, any attributes, substituted definitions and live dependency helper overrides retain the native method.');

            $generated = $framework->generate();
            if ($action !== []) {
                $source = $generated['files']['framework/Route.php'];
                $start = strpos($source, 'public function excludedControllerMiddleware()');
                $guardAt = $start === false ? false : strpos($source, 'if (!$this->isControllerAction())', $start);
                $returnAt = $start === false ? false : strpos($source, 'return $this->attributeProvidedControllerMiddlewareExclusions($controllerClass, $controllerMethod);', $start);
                if ($guardAt !== false && $returnAt !== false && $guardAt < $returnAt) {
                    $source = substr_replace($source, $action[1], $returnAt, 0);
                    $generated['files']['framework/Route.php'] = substr_replace($source, $action[0], $guardAt, 0);
                }
            }
            $generated['map'][$route]['allow_loaded'] = true;

            return $generated;
        } catch (LogicException|ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('routes', 'fallback', 'controller-exclusion-attributes', $error->getMessage());

            return $empty;
        }
    }

    // Both handling and termination request exclusions. Keep that live attribute call, but
    // avoid reconstructing the same class and method twice for known plain controller names.
    private static function simpleAction(FrameworkClass $framework, string $root, array &$definitions): array
    {
        $actions = [
            'Illuminate\\Routing\\Route' => '09c9362619252a9f8cde31dc5ded6fd19fc0e38dafae711903aa17bb71169f2b',
            'Illuminate\\Routing\\RouteAction' => '941a290950bd89234513ff3adc140a61d39ffcbf9a36bf75cfcf144373e801a3',
            'Illuminate\\Support\\Str' => '007c2964dcc5209ef24f85e58125237665dfc8cd92fb047d63b298288117ff62',
        ];
        $checks = $live = [];
        foreach ($actions as $name => $hash) {
            $class = new ReflectionClass($name);
            $file = $class->getFileName();
            if ($class->getName() !== $name || $file === false || ! is_file($file) || Syntax::digest($file) !== $hash) {
                return [];
            }
            if ($name === 'Illuminate\\Routing\\Route') {
                continue;
            }
            Metadata::useClass($class);
            $definitions += Definition::of($class, $root);
            $key = var_export($name, true);
            $checks[] = '\\class_exists('.$key.', false) && \\Elide\\Runtime\\DefinitionPlan::accepts('.$key.', self::__ELIDE_EMPTY_EXCLUSION_DEFINITIONS)';
        }
        foreach (['Routing\\is_string', 'Support\\is_null', 'Support\\is_iterable', 'Support\\str_starts_with', 'Support\\str_contains', 'Support\\explode'] as $name) {
            $live[] = '! \\function_exists('.var_export('Illuminate\\'.$name, true).')';
        }
        foreach (['is_array', 'is_string', 'is_null', 'is_iterable', 'str_starts_with', 'str_contains', 'explode'] as $name) {
            $name = var_export($name, true);
            $checks[] = '\\function_exists('.$name.') && (new \\ReflectionFunction('.$name.'))->isInternal()';
        }
        $method = $framework->declaration->getMethod('excludedControllerMiddleware');
        if ($method === null || count($method->stmts ?? []) !== 3) {
            return [];
        }
        $prefix = GeneratedSyntax::method(strtr(<<<'PHP'
private function prefix() {
    static $__elidePlainActions, $__elideActionMetadata;
    if ($__elidePlainActions && $this::class === self::class
        && isset($this->action) && \is_array($this->action) && isset($this->action['uses']) && \is_string($this->action['uses']) && __LIVE__) {
        $parts = \explode('@', $this->action['uses'], 2);
        if (isset($parts[1]) && isset(self::__ELIDE_EMPTY_EXCLUSION_PLANS[$parts[0]][$parts[1]])) {
            return $this->attributeProvidedControllerMiddlewareExclusions($parts[0], $parts[1]);
        }
    }
}
PHP, ['__LIVE__' => implode(' && ', $live)]));
        // Prime every native helper lookup before eliding a parse. Never cache the action or attributes.
        $prime = GeneratedSyntax::method(strtr(<<<'PHP'
private function prime() {
    if ($__elidePlainActions === null && $this::class === self::class
        && __LIVE__ && ($__elideActionMetadata ??= (__CHECKS__)) && isset($this->action) && \is_array($this->action) && isset($this->action['uses'])
        && \is_string($this->action['uses']) && \is_string($controllerClass) && \is_string($controllerMethod)
        && $this->action['uses'] === $controllerClass.'@'.$controllerMethod && isset(self::__ELIDE_EMPTY_EXCLUSION_PLANS[$controllerClass][$controllerMethod])) {
        $__elidePlainActions = true;
    }
}
PHP, ['__LIVE__' => implode(' && ', $live), '__CHECKS__' => implode(' && ', $checks)]));
        $printer = new Standard;

        return [MethodBodySource::singleLine($printer->prettyPrint($prefix->stmts)), MethodBodySource::singleLine($printer->prettyPrint($prime->stmts))];
    }

    private const DEPENDENCIES = [
        'Illuminate\\Support\\Collection',
        'Illuminate\\Support\\Arr',
        'Illuminate\\Routing\\Attributes\\Controllers\\WithoutMiddleware',
    ];

    // Collection and Arr remain native SDK classes; their helper binding stays live.
    private const HELPERS = [
        'Illuminate\\Support\\array_merge', 'Illuminate\\Support\\array_filter', 'Illuminate\\Support\\array_values',
        'Illuminate\\Support\\array_keys', 'Illuminate\\Support\\array_map', 'Illuminate\\Support\\array_combine',
        'Illuminate\\Support\\is_array', 'Illuminate\\Support\\Traits\\is_null', 'Illuminate\\Support\\Traits\\is_scalar',
    ];

    private static function verify(): void
    {
        $collection = 'Illuminate\\Support\\Collection';
        $arr = 'Illuminate\\Support\\Arr';
        $reflection = new ReflectionClass($collection);
        $items = $reflection->getProperty('items');
        if ($reflection->hasMethod('__destruct') || $items->isStatic() || $items->getHooks() !== []
            || $items->getDeclaringClass()->getName() !== $collection) {
            throw new LogicException('Controller exclusions require ordinary native collection storage and destruction.');
        }
        $recipes = [
            [$collection, '__construct', 'public function __construct($items = []) { $this->items = $this->getArrayableItems($items); }'],
            [$collection, 'newInstance', 'protected function newInstance($items = []) { return new static($items); }'],
            [$collection, 'all', 'public function all() { return $this->items; }'],
            [$collection, 'merge', 'public function merge($items) { return $this->newInstance(array_merge($this->items, $this->getArrayableItems($items))); }'],
            [$collection, 'map', 'public function map(callable $callback) { return $this->newInstance(\\Illuminate\\Support\\Arr::map($this->items, $callback)); }'],
            [$collection, 'filter', 'public function filter(?callable $callback = null) { if ($callback) { return $this->newInstance(\\Illuminate\\Support\\Arr::where($this->items, $callback)); } return $this->newInstance(array_filter($this->items)); }'],
            [$collection, 'values', 'public function values() { return $this->newInstance(array_values($this->items)); }'],
            [$collection, 'getArrayableItems', 'protected function getArrayableItems($items) { return is_null($items) || is_scalar($items) || $items instanceof \\UnitEnum ? \\Illuminate\\Support\\Arr::wrap($items) : \\Illuminate\\Support\\Arr::from($items); }'],
            [$arr, 'map', 'public static function map(array $array, callable $callback) { $keys = array_keys($array); try { $items = array_map($callback, $array, $keys); } catch (\\ArgumentCountError) { $items = array_map($callback, $array); } return array_combine($keys, $items); }'],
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
        ];
        foreach ($recipes as [$class, $method, $source]) {
            if (! method_exists($class, $method) || ! NativeMethod::matches(NativeMethod::read($class, $method), $source)) {
                throw new LogicException('Unsupported controller exclusion dependency: '.$class.'::'.$method);
            }
        }
    }

    private const PROTOCOL = <<<'PHP'
protected function attributeProvidedControllerMiddlewareExclusions(string $class, string $method): array {
    try {
        $reflectionClass = new \ReflectionClass($class);
        $reflectionMethod = $reflectionClass->getMethod($method);
    } catch (\ReflectionException) { return []; }
    $attributes = new \Illuminate\Support\Collection;
    $current = $reflectionClass;
    while ($current) {
        $classAttributes = array_reverse($current->getAttributes(
            \Illuminate\Routing\Attributes\Controllers\WithoutMiddleware::class, \ReflectionAttribute::IS_INSTANCEOF
        ));
        foreach ($classAttributes as $attribute) { $attributes->prepend($attribute); }
        $current = $current->getParentClass();
    }
    return $attributes->merge(
        $reflectionMethod->getAttributes(\Illuminate\Routing\Attributes\Controllers\WithoutMiddleware::class, \ReflectionAttribute::IS_INSTANCEOF)
    )->map(function (\ReflectionAttribute $attribute) use ($method) {
        $instance = $attribute->newInstance();
        return static::methodExcludedByOptions(
            $method, ['only' => $instance->only, 'except' => $instance->except],
        ) ? null : $instance->middleware;
    })->filter()->values()->all();
}
PHP;
}
