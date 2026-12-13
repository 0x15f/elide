<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Diagnostic;
use Elide\Runtime\FrameworkOverlay;
use Elide\Source\Definition;
use Elide\Source\Metadata;
use Elide\Source\Syntax;
use LogicException;
use ReflectionClass;
use ReflectionFunction;

/** Preserve request traversal, byte limits and all live middleware callbacks. */
final class RequestCleanupCompiler
{
    public array $diagnostics = [];

    private const SCOPE = 'Illuminate\\Foundation\\Http\\Middleware\\';

    private const BASE = self::SCOPE.'TransformsRequest';

    private const TRIM = self::SCOPE.'TrimStrings';

    private const STR = 'Illuminate\\Support\\Str';

    private const SDK = [
        self::BASE => ['e73823583c8fdbadc3214513c9da43f73cec5290714509818d66a7615a3a25d2', '810c6337ae04d12c684d6023e2ab91c610aa3d24d506a85920c216eb8e1f0884'],
        self::TRIM => ['50ae44c3fa8ff5ff06eb98ea696c7e10e94fd214112b33c5a1bc9957b59239eb', '694c2fdb62890084f8d204320a7c4cab4ff2c9b49c8b972d43791d93faca23df'],
        self::SCOPE.'ConvertEmptyStringsToNull' => ['64ae32b200990166e5fffb143658f88f5eb457a8cfb2bb5677f39cd77655198c', 'a38c6f7a7cdc7e771df59b2fa7fe20abbc73f80eb249f5040b09c76ec2d8cbb0'],
        self::STR => ['007c2964dcc5209ef24f85e58125237665dfc8cd92fb047d63b298288117ff62', '4c9bd077de3fa26d279cdfb71878d9b1a21fed2676c584be4018033f95d4364a'],
    ];

    public function compile(string $root, bool $stockHelpers): array
    {
        $empty = ['files' => [], 'map' => []];
        if (! $stockHelpers) {
            return $empty;
        }

        try {
            $definitions = $paths = $map = $files = [];
            foreach (self::SDK as $name => $digests) {
                $reflection = new ReflectionClass($name);
                $source = $reflection->getFileName();
                if ($reflection->getName() !== $name || ! $source || ! is_file($source) || ! in_array(Syntax::digest($source), $digests, true)) {
                    throw new LogicException('Unsupported request middleware dependency: '.$name);
                }
                $paths[$name] = $source;
                Metadata::useClass($reflection);
                $definitions[$name] = Definition::of($reflection, $root);
            }

            $scalarHelpers = self::helpers(self::SCOPE, ['is_array', 'is_string']);
            $patternHelpers = self::helpers('Illuminate\\Support\\', ['is_iterable', 'preg_match', 'preg_quote', 'str_replace'], ['is_string']);
            foreach ([self::BASE, self::TRIM] as $class) {
                $file = $paths[$class];
                $original = str_starts_with($file, $root.'/') ? ['project' => substr($file, strlen($root) + 1)] : ['external' => $file];
                $path = 'framework/'.basename($file);
                $map[$class] = ['file' => $path, 'original' => $original, 'allow_loaded' => true];
                $files[$path] = $class === self::BASE
                    ? self::scalars($file, $scalarHelpers, $definitions[self::TRIM] + $definitions[self::SCOPE.'ConvertEmptyStringsToNull'])
                    : self::patterns($file, $patternHelpers, $definitions[self::STR]);
            }
            // Only the cast key has a guaranteed string type. A custom prefix may
            // trigger conversion or throw and must keep the native strlen frame.
            if (FrameworkOverlay::stockBuiltins(self::BASE, ['strlen'])) {
                $map[self::BASE]['builtins'] = ['strlen'];
                $path = $map[self::BASE]['file'];
                $files[$path] = str_replace('strlen((string) $key)', '\\strlen((string) $key)', $files[$path], $replacements);
                if ($replacements !== 1) {
                    throw new LogicException('Ambiguous builtin specialization site.');
                }
            }
            $this->diagnostics[] = new Diagnostic('pipelines', 'compiled', 'request-cleanup', 'Warm scalar cleanup and default trim patterns preserve recursive key limits, skip callbacks and PCRE order.');

            return ['files' => $files, 'map' => $map];
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('pipelines', 'fallback', 'request-cleanup', $error->getMessage());

            return $empty;
        }
    }

    /** Check globals in both processes. An application may supply namespace helpers after activation. */
    private static function helpers(string $scope, array $locals, array $extra = []): string
    {
        $checks = [];
        foreach (['function_exists', ...$locals, ...$extra] as $name) {
            if (! (new ReflectionFunction($name))->isInternal()) {
                throw new LogicException('Request cleanup requires internal helper: '.$name);
            }
            $checks[] = '(new \\ReflectionFunction('.var_export($name, true).'))->isInternal()';
        }
        $globals = implode(' && ', $checks);
        $checks = [];
        foreach ($locals as $name) {
            if (function_exists($scope.$name)) {
                throw new LogicException('Request cleanup requires stock helper: '.$scope.$name);
            }
            $checks[] = '!\\function_exists('.var_export($scope.$name, true).')';
        }

        return 'static $__elideInternal; if ($__elideInternal === null) { try { $__elideInternal = '.$globals.'; } catch (\\ReflectionException) { $__elideInternal=false; } } '
            .'$__elideHelpers = $__elideInternal && '.implode(' && ', $checks).';';
    }

    private static function scalars(string $file, string $helpers, array $definitions): string
    {
        $prefix = 'static $__elideModes = []; $__elideMode=$__elideModes[$this::class] ?? 0; ';
        $source = MethodBodySource::render($file, self::BASE, prefixes: ['cleanArray' => $prefix]);
        $native = '$cleaned = $this->cleanValue($keyPrefix.$key, $value);';

        // Leave nested arrays in the original frame. A first native leaf binds the
        // is_array and (for trimming) is_string call sites before any shortcut.
        $rewrite = <<<'SOURCE'
if ($__elideMode && \is_string($keyPrefix) && !\is_array($value) && ($__elideMode === 2 || !\is_string($value))) {
    $cleaned = $value === '' ? null : $value;
} else {
    __NATIVE__
    if (!$__elideMode && !isset($__elideModes[$this::class]) && ($this::class===TrimStrings::class || $this::class===ConvertEmptyStringsToNull::class)) {
        __HELPERS__
        if (!$__elideHelpers) {
            $__elideModes[$this::class] = 0;
        } elseif (!\is_array($value)) {
            $__elideModes[$this::class] = \Elide\Runtime\DefinitionPlan::accepts($this::class, __DEFINITIONS__) ? ($this::class===TrimStrings::class ? 1 : 2) : 0;
        }
    }
}
SOURCE;
        $rewrite = strtr($rewrite, ['__NATIVE__' => $native, '__HELPERS__' => $helpers, '__DEFINITIONS__' => var_export($definitions, true)]);
        $source = str_replace($native, MethodBodySource::singleLine($rewrite), $source, $count);
        if ($count !== 1) {
            throw new LogicException('Ambiguous request cleanValue call.');
        }

        return $source;
    }

    private static function patterns(string $file, string $helpers, array $definitions): string
    {
        $patterns = (new ReflectionClass(self::TRIM))->getDefaultProperties()['except'];
        $comparisons = [];
        foreach ($patterns as $pattern) {
            $regex = '#^'.\str_replace('\\*', '.*', \preg_quote($pattern, '#')).'\\z#su';
            $comparisons[] = '$key === '.var_export($pattern, true);
            $comparisons[] = '\\preg_match('.var_export($regex, true).', $key) === 1';
        }
        // Preserve each exact check and each PCRE invocation. An exact match on
        // the first name never reaches the regex helpers and cannot prime them.
        $prefix = <<<'SOURCE'
static $__elideReady;
if ($this::class === self::class && $except === __PATTERNS__) {
    if ($__elideReady && \is_string($key)) {
        return __MATCH__;
    }
    if ($__elideReady === null && $key !== __FIRST__) {
        $__elideResult = Str::is($except,$key);
        __HELPERS__
        if (!$__elideHelpers || !\Elide\Runtime\DefinitionPlan::accepts(Str::class,__DEFINITIONS__)) {
            $__elideReady=false;
        } elseif (\is_string($key)) {
            $__elideReady=true;
        }
        return $__elideResult;
    }
}
SOURCE;
        $prefix = strtr($prefix, ['__PATTERNS__' => var_export($patterns, true), '__FIRST__' => var_export($patterns[0], true), '__MATCH__' => implode(' || ', $comparisons), '__HELPERS__' => $helpers, '__DEFINITIONS__' => var_export($definitions, true)]);

        return MethodBodySource::render($file, self::TRIM, prefixes: ['shouldSkip' => $prefix]);
    }
}
