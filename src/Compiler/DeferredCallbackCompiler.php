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

/** Elide only empty duplicate removal, preserving callback order, dispatch and removal. */
final class DeferredCallbackCompiler
{
    public array $diagnostics = [];

    private const DEFERRED = 'Illuminate\Support\Defer\DeferredCallbackCollection';

    private const SDK = [
        self::DEFERRED => ['4c3b4a26a1353976cf2646dab5ed93d6942d9c90a65dd471035b001fa5a4a41d', 'd4273d7bb20a3c1c78bc317cfd9f12b6a7680fac09c2fd6305968be72af67ce5'],
        'Illuminate\Support\Collection' => ['0ec2569624f63c1693bb50a46a50a48263a2b8b92740d09355fd4e45090a840b', '5ee783ce423ed9f249878231d438049efec33f23ce99fb97b1695a1ee510108b'],
        'Illuminate\Support\Traits\EnumeratesValues' => ['591e3ad2dc361d086d38ce362707919bbb0565a784f5234fe89bfc7855716e0b', '594ad51a08959a8a5fa8276ed0daed2acc3e24fc8ba7365fc0a53a1c7e4e6c31'],
        'Illuminate\Support\Arr' => ['9da6dc4a87f77d70a3cb5f341ff712954ef7490fb8b28a45504ac37e80e819ed', 'f7bed29371936e33832d8ee6cc0f1cc31b44c33b22480a9db07446cf179b7a03'],
    ];

    private const HELPERS = ['is_array', 'is_null', 'array_reverse', 'array_values', 'array_filter', 'Traits\is_null', 'Traits\is_scalar', 'Traits\is_string', 'Traits\is_callable'];

    public function compile(string $root, bool $stockHelpers): array
    {
        $empty = ['files' => [], 'map' => []];
        if (! $stockHelpers) {
            return $empty;
        }
        try {
            if (defined('Illuminate\\Support\\ARRAY_FILTER_USE_BOTH')) {
                throw new LogicException('Deferred callbacks require native array filter flags.');
            }
            $definitions = [];
            $cold = $checks = $helpers = [];
            foreach (self::SDK as $name => $hashes) {
                $class = new ReflectionClass($name);
                $source = $class->getFileName();
                if ($class->getName() !== $name || $source === false || ! is_file($source) || ! in_array(Syntax::digest($source), $hashes, true)) {
                    throw new LogicException('Unsupported deferred callback dependency: '.$name);
                }
                if ($name === 'Illuminate\Support\Collection' && $class->hasMethod('__destruct')) {
                    throw new LogicException('Deferred callback collections require inert destruction.');
                }
                Metadata::useClass($class);
                if ($name === self::DEFERRED) {
                    $file = $source;

                    continue;
                }
                $definitions += Definition::of($class, $root);
                if (! $class->isTrait()) {
                    $cold[] = '\\class_exists('.var_export($name, true).', false)';
                    $checks[] = '\\Elide\\Runtime\\DefinitionPlan::accepts('.var_export($name, true).', $__elideDeferDefinitions)';
                }
            }
            foreach (self::HELPERS as $suffix) {
                $name = 'Illuminate\\Support\\'.$suffix;
                $global = basename(str_replace('\\', '/', $suffix));
                if (function_exists($name) || ! function_exists($global) || ! (new ReflectionFunction($global))->isInternal()) {
                    throw new LogicException('Deferred callback collections require native helper binding: '.$name);
                }
                $helpers[] = '! \\function_exists('.var_export($name, true).')';
                $checks[] = '\\function_exists('.var_export($global, true).') && (new \\ReflectionFunction('.var_export($global, true).'))->isInternal()';
            }
            // An empty PHP array can still append at a nonzero key after unset().
            // Native reverse/unique/reverse/values replaces it with a fresh indexed array.
            // Prime all native helper sites once, keeping their first-call binding intact.
            $prefix = 'static $__elideDrained = false, $__elideDeferReady, $__elideDeferDefinitions = '.var_export($definitions, true).'; '
                .'if ($__elideDrained && $this::class === self::class && isset($this->callbacks) && $this->callbacks === []'
                .' && ($__elideDeferReady ??= ('.implode(' && ', $cold).' ? '.implode(' && ', $checks).' : null)) === true'
                .' && ! \\defined(\'Illuminate\\\\Support\\\\ARRAY_FILTER_USE_BOTH\')'
                .' && '.implode(' && ', $helpers).') { $this->callbacks = []; return $this; }';
            $prime = 'if ($this::class === self::class) { $__elideDrained = true; }';
            $source = MethodBodySource::render($file, self::DEFERRED, insertions: ['forgetDuplicates' => [0 => $prefix, 1 => $prime]]);
            $original = str_starts_with($file, $root.'/') ? ['project' => substr($file, strlen($root) + 1)] : ['external' => $file];
            $path = 'framework/DeferredCallbackCollection.php';
            $this->diagnostics[] = new Diagnostic('pipelines', 'compiled', 'deferred-callbacks', 'Empty queues preserve index reset. Nonempty queues, subclasses, preloaded definitions and custom helpers retain native deduplication.');

            return ['files' => [$path => $source], 'map' => [self::DEFERRED => ['file' => $path, 'original' => $original, 'allow_loaded' => true]]];
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('pipelines', 'fallback', 'deferred-callbacks', $error->getMessage());

            return $empty;
        }
    }
}
