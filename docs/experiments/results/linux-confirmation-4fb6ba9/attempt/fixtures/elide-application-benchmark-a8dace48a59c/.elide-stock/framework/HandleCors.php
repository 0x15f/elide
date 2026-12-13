<?php

namespace Illuminate\Http\Middleware;

use Closure;
use Fruitcake\Cors\CorsService;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

class HandleCors
{
    /**
     * The container instance.
     *
     * @var \Illuminate\Contracts\Container\Container
     */
    protected $container;

    /**
     * The CORS service instance.
     *
     * @var \Fruitcake\Cors\CorsService
     */
    protected $cors;

    /**
     * All of the registered skip callbacks.
     *
     * @var array<int, \Closure(\Illuminate\Http\Request): bool>
     */
    protected static $skipCallbacks = [];

    /**
     * Create a new middleware instance.
     */
    public function __construct(Container $container, CorsService $cors)
    {
        $this->container = $container;
        $this->cors = $cors;
    }

    /**
     * Handle the incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function handle($request, Closure $next)
    {
        foreach (static::$skipCallbacks as $callback) {
            if ($callback($request)) {
                return $next($request);
            }
        }

        if (! $this->hasMatchingPath($request)) {
            return $next($request);
        }

        $this->cors->setOptions($this->container['config']->get('cors', []));

        if ($this->cors->isPreflightRequest($request)) {
            $response = $this->cors->handlePreflightRequest($request);

            $this->cors->varyHeader($response, 'Access-Control-Request-Method');

            return $response;
        }

        $response = $next($request);

        if ($request->getMethod() === 'OPTIONS') {
            $this->cors->varyHeader($response, 'Access-Control-Request-Method');
        }

        return $this->cors->addActualRequestHeaders($response, $request);
    }

    /**
     * Get the path from the configuration to determine if the CORS service should run.
     */
    protected function hasMatchingPath(Request $request): bool
    {
        $paths = $this->getPathsByHost($request->getHost());

        static $__elideCorsReady, $__elideCorsDefinitions = array ( 'ArrayAccess' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Illuminate\\Contracts\\Support\\Arrayable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Http\\Concerns\\CanBePrecognitive' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/CanBePrecognitive.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Http\\Concerns\\InteractsWithContentTypes' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithContentTypes.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Http\\Concerns\\InteractsWithFlashData' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithFlashData.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Http\\Concerns\\InteractsWithInput' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithInput.php', 'parent' => NULL, 'traits' => array ( 0 => 'Illuminate\\Support\\Traits\\Dumpable', 1 => 'Illuminate\\Support\\Traits\\InteractsWithData', ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Http\\Request' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Request.php', 'parent' => 'Symfony\\Component\\HttpFoundation\\Request', 'traits' => array ( 0 => 'Illuminate\\Http\\Concerns\\CanBePrecognitive', 1 => 'Illuminate\\Http\\Concerns\\InteractsWithContentTypes', 2 => 'Illuminate\\Http\\Concerns\\InteractsWithFlashData', 3 => 'Illuminate\\Http\\Concerns\\InteractsWithInput', 4 => 'Illuminate\\Support\\Traits\\Conditionable', 5 => 'Illuminate\\Support\\Traits\\Macroable', ), 'interfaces' => array ( 0 => 'ArrayAccess', 1 => 'Illuminate\\Contracts\\Support\\Arrayable', 2 => 'Stringable', ), 'instantiable' => true, ), 'Illuminate\\Support\\Traits\\Conditionable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Support\\Traits\\Dumpable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/Dumpable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Support\\Traits\\InteractsWithData' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/InteractsWithData.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Support\\Traits\\Macroable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Stringable' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Symfony\\Component\\HttpFoundation\\Request' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/symfony/http-foundation/Request.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( 0 => 'Stringable', ), 'instantiable' => true, ), 'Countable' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Illuminate\\Contracts\\Support\\CanBeEscapedWhenCastToString' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/CanBeEscapedWhenCastToString.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Contracts\\Support\\Jsonable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Jsonable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Support\\Collection' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Collection.php', 'parent' => NULL, 'traits' => array ( 0 => 'Illuminate\\Support\\Traits\\EnumeratesValues', 1 => 'Illuminate\\Support\\Traits\\Macroable', 2 => 'Illuminate\\Support\\Traits\\TransformsToResourceCollection', ), 'interfaces' => array ( 0 => 'ArrayAccess', 1 => 'Countable', 2 => 'Illuminate\\Contracts\\Support\\Arrayable', 3 => 'Illuminate\\Contracts\\Support\\CanBeEscapedWhenCastToString', 4 => 'Illuminate\\Contracts\\Support\\Jsonable', 5 => 'Illuminate\\Support\\Enumerable', 6 => 'IteratorAggregate', 7 => 'JsonSerializable', 8 => 'Stringable', 9 => 'Traversable', ), 'instantiable' => true, ), 'Illuminate\\Support\\Enumerable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Enumerable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( 0 => 'Countable', 1 => 'Illuminate\\Contracts\\Support\\Arrayable', 2 => 'Illuminate\\Contracts\\Support\\Jsonable', 3 => 'IteratorAggregate', 4 => 'JsonSerializable', 5 => 'Stringable', 6 => 'Traversable', ), 'instantiable' => false, ), 'Illuminate\\Support\\Traits\\EnumeratesValues' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php', 'parent' => NULL, 'traits' => array ( 0 => 'Illuminate\\Support\\Traits\\Conditionable', ), 'interfaces' => array ( ), 'instantiable' => false, ), 'Illuminate\\Support\\Traits\\TransformsToResourceCollection' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/TransformsToResourceCollection.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), 'IteratorAggregate' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( 0 => 'Traversable', ), ), 'JsonSerializable' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Traversable' => array ( 'internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array ( ), ), 'Illuminate\\Support\\Arr' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array ( 0 => 'Illuminate\\Support\\Traits\\Macroable', ), 'interfaces' => array ( ), 'instantiable' => true, ), 'Illuminate\\Support\\Str' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Str.php', 'parent' => NULL, 'traits' => array ( 0 => 'Illuminate\\Support\\Traits\\Macroable', ), 'interfaces' => array ( ), 'instantiable' => true, ), ); $__elideCors = $paths !== [] && $this::class === self::class && $request::class === Request::class && ($__elideCorsReady ??= (\class_exists('Illuminate\\Http\\Request', false) && \class_exists('Illuminate\\Support\\Collection', false) && \class_exists('Illuminate\\Support\\Arr', false) && \class_exists('Illuminate\\Support\\Str', false) ? \Elide\Runtime\DefinitionPlan::accepts('Illuminate\\Http\\Request', $__elideCorsDefinitions) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\\Support\\Collection', $__elideCorsDefinitions) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\\Support\\Arr', $__elideCorsDefinitions) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\\Support\\Str', $__elideCorsDefinitions) && \function_exists('is_array') && (new \ReflectionFunction('is_array'))->isInternal() && \function_exists('func_num_args') && (new \ReflectionFunction('func_num_args'))->isInternal() && \function_exists('array_any') && (new \ReflectionFunction('array_any'))->isInternal() && \function_exists('is_null') && (new \ReflectionFunction('is_null'))->isInternal() && \function_exists('is_scalar') && (new \ReflectionFunction('is_scalar'))->isInternal() && \function_exists('is_string') && (new \ReflectionFunction('is_string'))->isInternal() && \function_exists('is_callable') && (new \ReflectionFunction('is_callable'))->isInternal() : null)) === true && ! \function_exists('Illuminate\\Support\\is_array') && ! \function_exists('Illuminate\\Support\\func_num_args') && ! \function_exists('Illuminate\\Support\\array_any') && ! \function_exists('Illuminate\\Support\\Traits\\is_null') && ! \function_exists('Illuminate\\Support\\Traits\\is_scalar') && ! \function_exists('Illuminate\\Support\\Traits\\is_string') && ! \function_exists('Illuminate\\Support\\Traits\\is_callable');  foreach ($paths as $path) {
            if ($path !== '/') {
                $path = trim($path, '/');
            }

            if ($__elideCors && \is_string($path) ? (\Illuminate\Support\Str::is($path, $request->fullUrl()) || \Illuminate\Support\Str::is($path, $request->decodedPath())) : ($request->fullUrlIs($path) || $request->is($path))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the CORS paths for the given host.
     *
     * @return array
     */
    protected function getPathsByHost(string $host)
    {
        $paths = $this->container['config']->get('cors.paths', []);

        return $paths[$host] ?? array_filter($paths, function ($path) {
            return is_string($path);
        });
    }

    /**
     * Register a callback that instructs the middleware to be skipped.
     *
     * @return void
     */
    public static function skipWhen(Closure $callback)
    {
        static::$skipCallbacks[] = $callback;
    }

    /**
     * Flush the middleware's global state.
     *
     * @return void
     */
    public static function flushState()
    {
        static::$skipCallbacks = [];
    }
}
