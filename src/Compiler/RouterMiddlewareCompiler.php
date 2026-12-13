<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Diagnostic;
use Elide\Source\Definition;
use Elide\Source\Metadata;
use LogicException;
use PhpParser\Node\Stmt\Class_;
use PhpParser\ParserFactory;
use ReflectionClass;
use ReflectionFunction;

/** Avoid collection transformations for a flat, unaliased live middleware list. */
final class RouterMiddlewareCompiler
{
    public array $diagnostics = [];

    public function compile(string $root, bool $stockHelpers = false): array
    {
        $empty = ['files' => [], 'map' => []];
        if (! $stockHelpers) {
            $this->diagnostics[] = new Diagnostic('pipelines', 'fallback', 'router-middleware', 'Flat middleware specialization requires the stock-helper namespace contract.');

            return $empty;
        }
        try {
            RouterMiddlewareProtocol::verify();
            $router = 'Illuminate\\Routing\\Router';
            $reflection = new ReflectionClass($router);
            if ($reflection->hasMethod('__get') || $reflection->hasMethod('__isset')) {
                throw new LogicException('Router middleware requires storage without magic accessors.');
            }
            foreach (['middleware', 'middlewareGroups', 'middlewarePriority'] as $property) {
                if (! $reflection->hasProperty($property)) {
                    throw new LogicException('Router middleware requires ordinary mapping and priority properties.');
                }
                $storage = $reflection->getProperty($property);
                if ($storage->isStatic() || $storage->getHooks() !== []) {
                    throw new LogicException('Router middleware requires ordinary mapping and priority properties.');
                }
            }
            $framework = new FrameworkClass($router, $root, 'framework/Router.php', true);
            $method = $framework->declaration->getMethod('resolveMiddleware');
            if ($method === null || ! NativeMethod::matches($method, self::PROTOCOL)) {
                throw new LogicException('Installed router middleware resolution protocol is unsupported.');
            }
            $definitions = [];
            foreach (['Illuminate\\Support\\Collection', 'Illuminate\\Support\\Arr', 'Illuminate\\Routing\\MiddlewareNameResolver'] as $name) {
                $class = new ReflectionClass($name);
                $definitions += Definition::of($class, $root);
                Metadata::useClass($class);
            }
            foreach (['__elideMiddlewareDependencies', '__ELIDE_MIDDLEWARE_DEFINITIONS'] as $name) {
                if ((new ReflectionClass($router))->hasProperty($name) || (new ReflectionClass($router))->hasConstant($name)) {
                    throw new LogicException('Router middleware metadata name conflicts with the SDK.');
                }
            }
            $trivialSort = self::trivialSort($root, $definitions);
            // Cold dependencies follow the native path and its original autoload ordering.
            // No route, middleware object, alias, group or priority array is cached.
            // Collection checks array inputs in EnumeratesValues, then Arr::from.
            // Keep those helpers live even when the final Collection is elided.
            $prefix = GeneratedSyntax::method(str_replace('__TRIVIAL_SORT__', $trivialSort, <<<'PHP'
public function prefix() {
    if ($this::class === self::class && $excluded === []
        && ! \function_exists('Illuminate\\Support\\Traits\\is_null')
        && ! \function_exists('Illuminate\\Support\\Traits\\is_scalar')
        && ! \function_exists('Illuminate\\Support\\is_array')
        && isset($this->middleware, $this->middlewareGroups)
        && \is_array($this->middleware) && \is_array($this->middlewareGroups) && (
        self::$__elideMiddlewareDependencies ??= (
            \class_exists(\Illuminate\Support\Collection::class, false)
            && \class_exists(\Illuminate\Support\Arr::class, false)
            && \class_exists(\Illuminate\Routing\MiddlewareNameResolver::class, false)
            ? \Elide\Runtime\DefinitionPlan::accepts(\Illuminate\Support\Collection::class, self::__ELIDE_MIDDLEWARE_DEFINITIONS)
                && \Elide\Runtime\DefinitionPlan::accepts(\Illuminate\Support\Arr::class, self::__ELIDE_MIDDLEWARE_DEFINITIONS)
                && \Elide\Runtime\DefinitionPlan::accepts(\Illuminate\Routing\MiddlewareNameResolver::class, self::__ELIDE_MIDDLEWARE_DEFINITIONS)
            : null
        )
    ) === true) {
        $elideFlat = true;
        $elideNames = [];
        foreach ($middleware as $elideName) {
            if (! \is_string($elideName)) { $elideFlat = false; break; }
            $elideBase = \explode(':', $elideName, 2)[0];
            if (isset($this->middleware[$elideBase]) || isset($this->middleware[$elideName]) || isset($this->middlewareGroups[$elideName])) {
                $elideFlat = false; break;
            }
            $elideNames[] = $elideName;
        }
        if ($elideFlat) {
            __TRIVIAL_SORT__
            return $this->sortMiddleware(new \Illuminate\Support\Collection($elideNames));
        }
    }
}
PHP));
            $method->stmts = [...$prefix->stmts, ...$method->stmts];
            // Parse the declarations with the same owned syntax parser as method recipes.
            $declarations = (new ParserFactory)->createForNewestSupportedVersion()->parse('<?php class Metadata { private static ?bool $__elideMiddlewareDependencies = null; private const __ELIDE_MIDDLEWARE_DEFINITIONS = '.var_export($definitions, true).'; }');
            $metadata = $declarations[0] ?? null;
            if (! $metadata instanceof Class_) {
                throw new LogicException('Router middleware metadata declarations are invalid.');
            }
            $framework->declaration->stmts = [...$framework->declaration->stmts, ...$metadata->stmts];
            Metadata::useClass(new ReflectionClass($router));
            $this->diagnostics[] = new Diagnostic('pipelines', 'compiled', 'router-middleware', 'Flat unaliased middleware skips collection transformations; live exclusions, mappings, subclasses and cold dependencies retain native resolution. Middleware construction remains live.'.($trivialSort === '' ? '' : ' Warm empty and singleton lists with verified stock sorting have no ordering or duplicate work.'));

            return $framework->generate();
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('pipelines', 'fallback', 'router-middleware', $error->getMessage());

            return $empty;
        }
    }

    /** No list cache. Zero or one middleware cannot be reordered or deduplicated. */
    private static function trivialSort(string $root, array &$definitions): string
    {
        $router = 'Illuminate\\Routing\\Router';
        $sorted = 'Illuminate\\Routing\\SortedMiddleware';
        if (! class_exists($sorted) || ! function_exists('head')) {
            return '';
        }
        $class = new ReflectionClass($sorted);
        $file = $class->getFileName();
        $head = new ReflectionFunction('head');
        $helpers = $head->getFileName();
        if ($file === false || ! is_file($file) || ! in_array(hash_file('sha256', $file), ['3da3d3aa201ced3393121d52fc90893186bf1edd5e182ce57119c4063bfd9524', 'bc0beaae21b1293f37c295c8805897cad3e873d423ec64ac8246832f2775c793'], true)
            || $helpers === false || ! is_file($helpers) || ! in_array(hash_file('sha256', $helpers), ['03b76367adf5a10ede8753f5c97d1cc0e18a0b046f43866b3e91df2e4517285c', '0ab3c32b59702c826377fa2af8246cc11c803f7f69f86c41bfe84ab8fb86a8df'], true)
            || $class->hasMethod('__destruct')
            || ! NativeMethod::matches(NativeMethod::read($router, 'sortMiddleware'), 'protected function sortMiddleware(\\Illuminate\\Support\\Collection $middlewares) { return (new \\Illuminate\\Routing\\SortedMiddleware($this->middlewarePriority, $middlewares))->all(); }')
            || ! NativeMethod::matches(NativeMethod::read('Illuminate\\Support\\Collection', 'all'), 'public function all() { return $this->items; }')
            || ! NativeMethod::matches(NativeMethod::read($router, 'uniqueMiddleware'), <<<'PHP'
public static function uniqueMiddleware(array $middleware) {
    $seen = [];
    $result = [];
    foreach ($middleware as $value) {
        $key = \is_object($value) ? \spl_object_id($value) : $value;
        if (! isset($seen[$key])) {
            $seen[$key] = true;
            $result[] = $value;
        }
    }
    return $result;
}
PHP)) {
            return '';
        }
        $definitions += Definition::of($class, $root);
        Metadata::useClass($class);
        Metadata::useFile($helpers);
        $identity = str_starts_with($helpers, $root.'/')
            ? '\\Elide\\Generated\\PROJECT_ROOT.'.var_export(substr($helpers, strlen($root)), true)
            : var_export($helpers, true);
        $internal = $live = '';
        foreach (['is_string', 'is_null', 'array_search', 'class_implements', 'class_parents', 'explode', 'head'] as $name) {
            $live .= ' && ! \\function_exists('.var_export('Illuminate\\Routing\\'.$name, true).')';
        }
        foreach (['is_string', 'is_null', 'is_scalar', 'is_array', 'array_search', 'class_implements', 'class_parents', 'explode', 'array_first', 'is_object', 'class_exists'] as $name) {
            $internal .= ' && \\function_exists('.var_export($name, true).') && (new \\ReflectionFunction('.var_export($name, true).'))->isInternal()';
        }

        return strtr(<<<'PHP'
static $__elideTrivialSort;
if (! isset($elideNames[1]) && isset($this->middlewarePriority) && \is_array($this->middlewarePriority)
    && \class_exists(\Illuminate\Routing\SortedMiddleware::class, false)
    && ($__elideTrivialSort ??= (\Elide\Runtime\DefinitionPlan::accepts(\Illuminate\Routing\SortedMiddleware::class, self::__ELIDE_MIDDLEWARE_DEFINITIONS)
        && \function_exists('head') && (new \ReflectionFunction('head'))->getFileName() === __HEAD__ __INTERNAL__))) {
    if ($elideNames === []) { return []; }
    if (\class_exists($elideBase, false) __LIVE__) {
        $elideSafePriority = true;
        foreach ($this->middlewarePriority as $elidePriority) {
            if (! \is_string($elidePriority)) { $elideSafePriority = false; break; }
        }
        if ($elideSafePriority) { return $elideNames; }
        unset($elidePriority);
    }
}
PHP, ['__HEAD__' => $identity, '__INTERNAL__' => $internal, '__LIVE__' => $live]);
    }

    private const PROTOCOL = <<<'PHP'
public function resolveMiddleware(array $middleware, array $excluded = []) {
    $excluded = $excluded === [] ? $excluded : (new \Illuminate\Support\Collection($excluded))
        ->map(fn ($name) => (array) \Illuminate\Routing\MiddlewareNameResolver::resolve($name, $this->middleware, $this->middlewareGroups))
        ->flatten()->values()->all();
    $middleware = (new \Illuminate\Support\Collection($middleware))
        ->map(fn ($name) => (array) \Illuminate\Routing\MiddlewareNameResolver::resolve($name, $this->middleware, $this->middlewareGroups))
        ->flatten()
        ->when(! empty($excluded), fn ($collection) => $collection->reject(function ($name) use ($excluded) {
            if ($name instanceof \Closure) { return false; }
            if (in_array($name, $excluded, true)) { return true; }
            if (! class_exists($name)) { return false; }
            $reflection = new \ReflectionClass($name);
            return (new \Illuminate\Support\Collection($excluded))->contains(fn ($exclude) => class_exists($exclude) && $reflection->isSubclassOf($exclude));
        }))->values();
    return $this->sortMiddleware($middleware);
}
PHP;
}
