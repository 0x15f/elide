<?php

namespace Illuminate\Foundation\Http\Middleware;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class TrimStrings extends TransformsRequest
{
    /**
     * The attributes that should not be trimmed.
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * The globally ignored attributes that should not be trimmed.
     *
     * @var array
     */
    protected static $neverTrim = [];

    /**
     * All of the registered skip callbacks.
     *
     * @var array
     */
    protected static $skipCallbacks = [];

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        foreach (static::$skipCallbacks as $callback) {
            if ($callback($request)) {
                return $next($request);
            }
        }

        return parent::handle($request, $next);
    }

    /**
     * Transform the given value.
     *
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    protected function transform($key, $value)
    {
        if (! is_string($value)) {
            return $value;
        }

        $except = array_merge($this->except, static::$neverTrim);

        if ($this->shouldSkip($key, $except)) {
            return $value;
        }

        return Str::trim($value);
    }

    /**
     * Determine if the given key should be skipped.
     *
     * @param  string  $key
     * @param  array  $except
     * @return bool
     */
    protected function shouldSkip($key, $except)
    {
        static $__elideReady; if ($this::class === self::class && $except === array ( 0 => 'current_password', 1 => 'password', 2 => 'password_confirmation', )) { if ($__elideReady && \is_string($key)) { return $key === 'current_password' || \preg_match('#^current_password\\z#su', $key) === 1 || $key === 'password' || \preg_match('#^password\\z#su', $key) === 1 || $key === 'password_confirmation' || \preg_match('#^password_confirmation\\z#su', $key) === 1; } if ($__elideReady === null && $key !== 'current_password') { $__elideResult = Str::is($except,$key); static $__elideInternal; if ($__elideInternal === null) { try { $__elideInternal = (new \ReflectionFunction('function_exists'))->isInternal() && (new \ReflectionFunction('is_iterable'))->isInternal() && (new \ReflectionFunction('preg_match'))->isInternal() && (new \ReflectionFunction('preg_quote'))->isInternal() && (new \ReflectionFunction('str_replace'))->isInternal() && (new \ReflectionFunction('is_string'))->isInternal(); } catch (\ReflectionException) { $__elideInternal=false; } } $__elideHelpers = $__elideInternal && !\function_exists('Illuminate\\Support\\is_iterable') && !\function_exists('Illuminate\\Support\\preg_match') && !\function_exists('Illuminate\\Support\\preg_quote') && !\function_exists('Illuminate\\Support\\str_replace'); if (!$__elideHelpers || !\Elide\Runtime\DefinitionPlan::accepts(Str::class,array ( 'Illuminate\\Support\\Str' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Str.php', 'parent' => NULL, 'traits' => array ( 0 => 'Illuminate\\Support\\Traits\\Macroable', ), 'interfaces' => array ( ), 'instantiable' => true, ), 'Illuminate\\Support\\Traits\\Macroable' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => false, ), ))) { $__elideReady=false; } elseif (\is_string($key)) { $__elideReady=true; } return $__elideResult; } } return Str::is($except, $key);
    }

    /**
     * Indicate that the given attributes should never be trimmed.
     *
     * @param  array|string  $attributes
     * @return void
     */
    public static function except($attributes)
    {
        static::$neverTrim = array_values(array_unique(
            array_merge(static::$neverTrim, Arr::wrap($attributes))
        ));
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
        static::$neverTrim = [];

        static::$skipCallbacks = [];
    }
}
