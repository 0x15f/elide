<?php

namespace Illuminate\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Symfony\Component\HttpFoundation\ParameterBag;

class TransformsRequest
{
    /**
     * The maximum cumulative size of the keys processed per request, in bytes.
     *
     * @var int
     */
    protected $maxKeyBytes = 20 * 1024 * 1024;

    /**
     * The cumulative size of the keys processed for the current request.
     *
     * @var int
     */
    protected $keyBytes = 0;

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $this->keyBytes = 0;

        $this->clean($request);

        return $next($request);
    }

    /**
     * Clean the request's data.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return void
     */
    protected function clean($request)
    {
        $this->cleanParameterBag($request->query);

        if ($request->isJson()) {
            $this->cleanParameterBag($request->json());
        } elseif ($request->request !== $request->query) {
            $this->cleanParameterBag($request->request);
        }
    }

    /**
     * Clean the data in the parameter bag.
     *
     * @return void
     */
    protected function cleanParameterBag(ParameterBag $bag)
    {
        $bag->replace($this->cleanArray($bag->all()));
    }

    /**
     * Clean the data in the given array.
     *
     * @param  string  $keyPrefix
     * @return array
     */
    protected function cleanArray(array $data, $keyPrefix = '')
    {
        static $__elideModes = []; $__elideMode=$__elideModes[$this::class] ?? 0;  $prefixLength = strlen($keyPrefix);

        foreach ($data as $key => $value) {
            $this->keyBytes += $prefixLength + \strlen((string) $key);

            if ($this->keyBytes > $this->maxKeyBytes) {
                throw new PostTooLargeException('The cumulative size of the input keys is too large.');
            }

            if ($__elideMode && \is_string($keyPrefix) && !\is_array($value) && ($__elideMode === 2 || !\is_string($value))) { $cleaned = $value === '' ? null : $value; } else { $cleaned = $this->cleanValue($keyPrefix.$key, $value); if (!$__elideMode && !isset($__elideModes[$this::class]) && ($this::class===TrimStrings::class || $this::class===ConvertEmptyStringsToNull::class)) { static $__elideInternal; if ($__elideInternal === null) { try { $__elideInternal = (new \ReflectionFunction('function_exists'))->isInternal() && (new \ReflectionFunction('is_array'))->isInternal() && (new \ReflectionFunction('is_string'))->isInternal(); } catch (\ReflectionException) { $__elideInternal=false; } } $__elideHelpers = $__elideInternal && !\function_exists('Illuminate\\Foundation\\Http\\Middleware\\is_array') && !\function_exists('Illuminate\\Foundation\\Http\\Middleware\\is_string'); if (!$__elideHelpers) { $__elideModes[$this::class] = 0; } elseif (!\is_array($value)) { $__elideModes[$this::class] = \Elide\Runtime\DefinitionPlan::accepts($this::class, array ( 'Illuminate\\Foundation\\Http\\Middleware\\TransformsRequest' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/TransformsRequest.php', 'parent' => NULL, 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => true, ), 'Illuminate\\Foundation\\Http\\Middleware\\TrimStrings' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/TrimStrings.php', 'parent' => 'Illuminate\\Foundation\\Http\\Middleware\\TransformsRequest', 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => true, ), 'Illuminate\\Foundation\\Http\\Middleware\\ConvertEmptyStringsToNull' => array ( 'external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/ConvertEmptyStringsToNull.php', 'parent' => 'Illuminate\\Foundation\\Http\\Middleware\\TransformsRequest', 'traits' => array ( ), 'interfaces' => array ( ), 'instantiable' => true, ), )) ? ($this::class===TrimStrings::class ? 1 : 2) : 0; } } } 

            // Avoid copying arrays when none of their values have changed...
            if ($cleaned !== $value) {
                $data[$key] = $cleaned;
            }
        }

        return $data;
    }

    /**
     * Clean the given value.
     *
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    protected function cleanValue($key, $value)
    {
        if (is_array($value)) {
            return $this->cleanArray($value, $key.'.');
        }

        return $this->transform($key, $value);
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
        return $value;
    }
}
