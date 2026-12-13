<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Diagnostic;
use Elide\Source\Definition;
use Elide\Source\Metadata;
use Elide\Source\Syntax;
use LogicException;
use ReflectionClass;
use ReflectionFunction;

final class ModelSerializationCompiler
{
    public array $diagnostics = [];

    private const MODEL = 'Illuminate\Database\Eloquent\Model';

    private const ATTRIBUTES = 'Illuminate\Database\Eloquent\Concerns\HasAttributes';

    private const RECURSION = 'Illuminate\Database\Eloquent\Concerns\PreventsCircularRecursion';

    private const SDK = [
        self::MODEL => '5125fa5c4baa14d1fd6e0eb3091ec007bb3760bda9f03f9e603d0dd83a2dcf22',
        self::ATTRIBUTES => '7b9163b91a121dfc1f4b81d7a4b60c2b179e540e9315da86a2f4b3f6175dab59',
        self::RECURSION => '51a5ca0e6a727d442e34aa183e40631ec9dc8327a7e3463929bc8a36b454b983',
        'Illuminate\Support\Onceable' => '47b6a38b6b0cfe7249268b9378ca898dda31fca4e577e4cbdb2d3c0f66ae5371',
        'Laravel\SerializableClosure\Support\ReflectionClosure' => 'f747b235be3c75abac27c65f1665d96ca72746f54be433c5ce2745ad3961e44f',
    ];

    private const CASTS = ['array', 'json', 'datetime', 'immutable_datetime', 'int', 'integer', 'string', 'bool', 'boolean'];

    /** Only ModelPass classes with stock helper binding and a verified hydration plan. */
    public function compile(array $models, string $root): array
    {
        $empty = ['files' => [], 'map' => []];
        try {
            $definitions = $plans = [];
            foreach (self::SDK as $name => $digest) {
                $class = new ReflectionClass($name);
                $file = $class->getFileName();
                if ($class->getName() !== $name || ! $file || ! is_file($file) || Syntax::digest($file) !== $digest) {
                    throw new LogicException('Unrecognized model serialization dependency.');
                }
                $definitions += Definition::of($class, $root);
                Metadata::useClass($class);
            }
            foreach ($models as $name) {
                $class = new ReflectionClass($name);
                $casts = $class->getDefaultProperties()['casts'];
                foreach ($casts as $cast) {
                    if (! in_array($cast, self::CASTS, true)) {
                        continue 2;
                    }
                }
                $plans[$name] = [['id' => 'int', ...$casts], $casts];
                $definitions += Definition::of($class, $root);
            }
            if ($plans === []) {
                return $empty;
            }

            $attributes = $this->attributes($root, $definitions, $plans);
            $recursion = $this->recursion($root, $definitions, $plans);
            $result = $empty;
            foreach ([self::ATTRIBUTES => $attributes, self::RECURSION => $recursion] as $name => $overlay) {
                $path = 'framework/'.(new ReflectionClass($name))->getShortName().'.php';
                $result['files'][$path] = $overlay['source'];
                $result['map'][$name] = ['file' => $path, 'original' => $overlay['original'], 'allow_loaded' => true];
                $this->diagnostics[] = new Diagnostic('models', 'compiled', $name, 'Guarded serialization for proven plain models. Cast storage and recursive object state remain live.');
            }

            return $result;
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('models', 'fallback', self::MODEL.'::toArray', $error->getMessage());

            return $empty;
        }
    }

    private function helpers(array $names): array
    {
        $live = $stock = [];
        foreach ($names as $namespace => $functions) {
            foreach ($functions as $name) {
                $helper = $namespace.'\\'.$name;
                if (($namespace !== '' && function_exists($helper)) || ! function_exists($name) || ! (new ReflectionFunction($name))->isInternal()) {
                    throw new LogicException('Custom helper retains native serialization: '.$helper);
                }
                if ($namespace !== '') {
                    $live[] = '! \\function_exists('.var_export($helper, true).')';
                }
                $stock[] = '\\function_exists('.var_export($name, true).') && (new \\ReflectionFunction('.var_export($name, true).'))->isInternal()';
            }
        }

        return ['LIVE' => implode(' && ', $live), 'STOCK' => implode(' && ', $stock)];
    }

    private function attributes(string $root, array $definitions, array $plans): array
    {
        $helpers = $this->helpers([
            'Illuminate\Database\Eloquent\Concerns' => ['array_key_exists', 'array_merge', 'in_array', 'is_null', 'str_contains', 'str_starts_with'],
            '' => ['is_scalar', 'is_array'],
        ]);
        $registry = (new ReflectionClass(self::MODEL))->getDefaultProperties()['primitiveCastTypes'];
        // Check again after each callback. A custom JSON decoder or date factory can
        // alter even the current field's class or enum cast before the native tail.
        $safe = <<<'CODE'
LIVE
&& ($castsProp ??= new \ReflectionProperty(self::class, 'casts'))->isInitialized($this)
&& ($incProp ??= new \ReflectionProperty(self::class, 'incrementing'))->isInitialized($this)
&& ($keyProp ??= new \ReflectionProperty(self::class, 'primaryKey'))->isInitialized($this)
&& ($typeProp ??= new \ReflectionProperty(self::class, 'keyType'))->isInitialized($this)
&& $this->incrementing === true && $this->primaryKey === 'id' && $this->keyType === 'int'
&& $this->casts === $plan[1]
&& static::$primitiveCastTypes === REGISTRY && \is_array(static::$castTypeCache)
CODE;
        $safe = strtr($safe, $helpers + ['REGISTRY' => var_export($registry, true)]);
        // A sparse or all-null row may never enter the native class/enum tail.
        // Bind helper calls with a proven non-null first key before skipping them.
        $prefix = <<<'CODE'
static $castsProp, $incProp, $keyProp, $typeProp;
static $definitions = DEFINITIONS, $plans = PLANS, $accepted = [], $warmed = [];
$ready = isset($plans[static::class]) && $mutatedAttributes === []
    && ($accepted[static::class] ??= STOCK && \Elide\Runtime\DefinitionPlan::accepts(static::class,$definitions))
    && ($plan = $plans[static::class]) && SAFE;
$eligible = $ready && isset($warmed[static::class]);
$prime = ! $eligible && $ready && $plan[0]['id'] === 'int' && (static::$castTypeCache['int'] ?? null) === 'int'
    && isset($attributes['id']) && \is_scalar($attributes['id']) && \ReflectionReference::fromArrayElement($attributes,'id') === null;
CODE;
        $prefix = strtr($prefix, $helpers + ['SAFE' => $safe, 'DEFINITIONS' => var_export($definitions, true), 'PLANS' => var_export($plans, true)]);
        $overlay = FrameworkTraitSource::render(new ReflectionClass(self::ATTRIBUTES), $root, 'addCastAttributesToArray', $prefix, 'if ($prime) { $warmed[static::class] = true; }', 'attributes');
        // Native castAttribute and serializeDate retain their original frames whenever
        // a conversion can call user code. A changed map falls through exactly once.
        // Reference writes may change the current cast, key or registry mid-assignment.
        $start = <<<'CODE'
if ($eligible && ($plan[0][$key] ?? null) === $value && \is_scalar($attributes[$key])
    && \ReflectionReference::fromArrayElement($attributes, $key) === null
    && (static::$castTypeCache[$value] ?? null) === $value) {
    switch ($value) {
        case 'int': case 'integer': $attributes[$key] = (int) $attributes[$key]; continue 2;
        case 'string': $attributes[$key] = (string) $attributes[$key]; continue 2;
        case 'bool': case 'boolean': $attributes[$key] = (bool) $attributes[$key]; continue 2;
    }
} else {
    $eligible = false;
}
CODE;
        $stop = 'if ($eligible && ! ($attributes[$key] instanceof Arrayable) && '.$safe.') { continue; } $eligible = false;';
        foreach ([
            '$attributes[$key] = $this->castAttribute(' => $start,
            'if (isset($attributes[$key]) && ($this->isCustomDateTimeCast($value)' => $stop,
        ] as $site => $before) {
            $overlay['source'] = str_replace($site, MethodBodySource::singleLine($before).$site, $overlay['source'], $count);
            if ($count !== 1) {
                throw new LogicException('Ambiguous serialization site.');
            }
        }

        return $overlay;
    }

    private function recursion(string $root, array $definitions, array $plans): array
    {
        $helpers = $this->helpers([
            'Illuminate\Database\Eloquent\Concerns' => ['debug_backtrace'],
            'Illuminate\Support' => ['is_null', 'str_contains', 'array_map', 'hash', 'sprintf', 'serialize'],
        ]);
        // The exact Model::toArray call supplies a zero-capture closure. Its native
        // hash depends only on this source location and the concrete class name.
        // Reuse that string alone. The trace, callback, Onceable and WeakMap stay live.
        $new = <<<'CODE'
static $known = KNOWN, $hashes = [], $definitions = DEFINITIONS, $accepted = [], $modelFile;
$fast = isset($known[static::class]) && LIVE && ($trace[0]['line'] ?? null) === 2084
    && ($trace[0]['file'] ?? null) === ($modelFile ??= (new \ReflectionClass(self::class))->getFileName())
    && ($trace[1]['function'] ?? null) === 'toArray'
    && ($trace[1]['class'] ?? null) === \Illuminate\Database\Eloquent\Model::class
    && ($trace[1]['object'] ?? null) === $this
    && ($accepted[static::class] ??= (\class_exists(Onceable::class, false) && \class_exists(\Laravel\SerializableClosure\Support\ReflectionClosure::class,false)
        ? STOCK && \Elide\Runtime\DefinitionPlan::accepts(static::class,$definitions)
        && \Elide\Runtime\DefinitionPlan::accepts(Onceable::class,$definitions)
        && \Elide\Runtime\DefinitionPlan::accepts(\Laravel\SerializableClosure\Support\ReflectionClosure::class,$definitions)
        : null));
if ($fast && isset($hashes[static::class])) {
    $onceable = new Onceable($hashes[static::class], $this, $callback);
} else {
    $onceable = Onceable::tryFromTrace($trace, $callback);
    if ($fast && $onceable !== null) { $hashes[static::class] = $onceable->hash; }
}
CODE;
        $new = strtr($new, $helpers + ['KNOWN' => var_export(array_fill_keys(array_keys($plans), true), true), 'DEFINITIONS' => var_export($definitions, true)]);
        $overlay = FrameworkTraitSource::render(new ReflectionClass(self::RECURSION), $root, 'withoutRecursion', '', '', null);
        $overlay['source'] = str_replace('$onceable = Onceable::tryFromTrace($trace, $callback);', MethodBodySource::singleLine($new), $overlay['source'], $count);
        if ($count !== 1) {
            throw new LogicException('Ambiguous recursion site.');
        }

        return $overlay;
    }
}
