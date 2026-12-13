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

/** Only remove parsing when the native kernel consumes a plain middleware name. */
final class TerminationCompiler
{
    public array $diagnostics = [];

    private const KERNEL = 'Illuminate\Foundation\Http\Kernel';

    private const SDK = [
        'f4025e249236353a5e3ba35b43abcdc2d9a77330970356b40c9e76211680272c',
        '9b5e787137463aed13372a8bbaaf0bf44307bc7e7190031325b72995df8eb383',
    ];

    public function compile(string $root, bool $stockHelpers): array
    {
        $empty = ['files' => [], 'map' => []];
        if (! $stockHelpers) {
            return $empty;
        }
        try {
            $kernel = new ReflectionClass(self::KERNEL);
            $file = $kernel->getFileName();
            if ($file === false || $kernel->getName() !== self::KERNEL || ! is_file($file)
                || ! in_array(Syntax::digest($file), self::SDK, true)) {
                throw new LogicException('Unsupported HTTP termination source.');
            }
            $live = $internal = [];
            foreach (['is_string', 'array_pad', 'explode', 'str_contains'] as $helper) {
                if (! function_exists($helper) || ! (new ReflectionFunction($helper))->isInternal()) {
                    throw new LogicException('HTTP termination requires native parser helpers.');
                }
                $name = var_export($helper, true);
                $internal[] = '\\function_exists('.$name.') && (new \\ReflectionFunction('.$name.'))->isInternal()';
                if ($helper !== 'str_contains') {
                    $local = 'Illuminate\\Foundation\\Http\\'.$helper;
                    if (function_exists($local)) {
                        throw new LogicException('HTTP termination requires stock parser helper namespaces.');
                    }
                    $live[] = '! \\function_exists('.var_export($local, true).')';
                }
            }
            Metadata::useClass($kernel);
            $original = str_starts_with($file, $root.'/') ? ['project' => substr($file, strlen($root) + 1)] : ['external' => $file];
            $guard = '\\Elide\\Runtime\\FrameworkOverlay::prepare('.var_export(self::KERNEL, true).', '.var_export($original, true).', '
                .var_export(['Illuminate\\Support\\InteractsWithTime'], true).', '.var_export(Definition::of($kernel, $root), true).', '
                .var_export(['Illuminate\\Contracts\\Http\\Kernel'], true).')';
            // Native merging, gathering, per-entry make, method_exists and terminate all stay in place.
            $prefix = 'static $__elideParserInternal, $__elideParserPrimed = false; '
                .'$__elidePlain = $this::class === self::class && ($__elideParserInternal ??= ('.implode(' && ', $internal).'))'
                .' && '.implode(' && ', $live).'; ';
            $source = MethodBodySource::render($file, self::KERNEL, guard: $guard, insertions: ['terminateMiddleware' => [1 => $prefix]]);
            $native = '[$name] = $this->parseMiddleware($middleware);';
            // A first native call binds all namespace lookups used for plain names. The second
            // explode site is only reached for parameterized names and remains native forever.
            $rewrite = 'if ($__elidePlain && $__elideParserPrimed && \\is_string($middleware) && ! \\str_contains($middleware, \':\')) { '
                .'$name = $middleware; } else { '.$native
                .' if ($__elidePlain && ! $__elideParserPrimed) { $__elideParserPrimed = '.implode(' && ', $live).'; } }';
            $source = str_replace($native, $rewrite, $source, $count);
            if ($count !== 1) {
                throw new LogicException('Ambiguous HTTP termination parser site.');
            }
            $path = 'framework/HttpKernel.php';
            $this->diagnostics[] = new Diagnostic('pipelines', 'compiled', 'kernel-termination', 'Warm plain middleware names retain live gathering, construction, termination and native parameter parsing.');

            return ['files' => [$path => $source], 'map' => [self::KERNEL => ['file' => $path, 'original' => $original, 'allow_loaded' => true]]];
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('pipelines', 'fallback', 'kernel-termination', $error->getMessage());

            return $empty;
        }
    }
}
