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

/** Specialize plain values without moving the SDK's macro, iterator or error frames. */
final class SupportBuiltinCompiler
{
    private const SDK = [
        'Illuminate\Support\Arr' => ['9da6dc4a87f77d70a3cb5f341ff712954ef7490fb8b28a45504ac37e80e819ed', 'f7bed29371936e33832d8ee6cc0f1cc31b44c33b22480a9db07446cf179b7a03'],
        'Illuminate\Support\Str' => ['007c2964dcc5209ef24f85e58125237665dfc8cd92fb047d63b298288117ff62', '4c9bd077de3fa26d279cdfb71878d9b1a21fed2676c584be4018033f95d4364a'],
    ];

    public array $diagnostics = [];

    public function compile(string $root): array
    {
        $files = $map = [];
        foreach (self::SDK as $class => $digests) {
            try {
                $reflection = new ReflectionClass($class);
                $file = $reflection->getFileName();
                if ($reflection->getName() !== $class || ! $file || ! is_file($file) || ! in_array(Syntax::digest($file), $digests, true)) {
                    throw new LogicException('Unsupported support class.');
                }
                $array = $reflection->getShortName() === 'Arr';
                $imports = $array ? ['is_array', 'is_null', 'is_float'] : ['is_null'];
                $builtins = [...$imports, ...($array ? ['is_int', 'is_string', 'array_key_exists'] : ['is_string', 'is_iterable', 'str_contains', 'str_starts_with'])];
                if (! FrameworkOverlay::stockBuiltins($class, $builtins)) {
                    throw new LogicException('Support helper binding is not stock.');
                }
                Metadata::useClass($reflection);
                $original = str_starts_with($file, $root.'/') ? ['project' => substr($file, strlen($root) + 1)] : ['external' => $file];
                $guard = '\\Elide\\Runtime\\FrameworkOverlay::prepare('.var_export($class, true).', '.var_export($original, true).', '
                    .var_export(['Illuminate\\Support\\Traits\\Macroable'], true).', '.var_export(Definition::of($reflection, $root), true).')';
                $prefixes = $array ? [
                    'get' => 'if (static::class === self::class && \\is_array($array) && (\\is_string($key) || \\is_int($key)) && \\array_key_exists($key, $array)) { return $array[$key]; }',
                    'exists' => 'if (\\is_array($array) && (\\is_string($key) || \\is_int($key))) { return \\array_key_exists($key, $array); }',
                ] : [
                    'contains' => 'if ($ignoreCase === false && \\is_string($haystack) && \\is_string($needles)) { return $needles !== \'\' && \\str_contains($haystack, $needles); }',
                    'startsWith' => 'if (\\is_string($haystack) && \\is_string($needles)) { return $needles !== \'\' && \\str_starts_with($haystack, $needles); }',
                ];
                $source = MethodBodySource::render($file, $class, prefixes: $prefixes, guard: $guard);
                $path = 'framework/'.$reflection->getShortName().'.php';
                $specialized = str_replace('namespace Illuminate\\Support;', 'namespace Illuminate\\Support; use function '.implode(', ', $imports).';', $source, $replacements);
                if ($replacements !== 1) {
                    throw new LogicException('Ambiguous builtin specialization site.');
                }
                $files[$path] = $specialized;
                $map[$class] = ['file' => $path, 'original' => $original, 'allow_loaded' => true, 'builtins' => $builtins];
                $this->diagnostics[] = new Diagnostic('pipelines', 'compiled', $class, 'Plain array keys and string predicates use internal functions on supported SDK sources.');
            } catch (LogicException|\ReflectionException $error) {
                $this->diagnostics[] = new Diagnostic('pipelines', 'fallback', $class, $error->getMessage());
            }
        }

        return compact('files', 'map');
    }
}
