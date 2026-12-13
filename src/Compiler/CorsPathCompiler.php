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

/** Collapse only the singleton collections used for CORS string matches. */
final class CorsPathCompiler
{
    public array $diagnostics = [];

    private const MIDDLEWARE = 'Illuminate\Http\Middleware\HandleCors';

    private const SDK = [
        self::MIDDLEWARE => ['1aa053b7750a5d54e33256ee3a29d2053f255f75689a7520ed1409885bcd18cb', 'b6e8254bbe6be49a9cea1dba8f1fb41f52821e9a4112c52df4f5f32ca6dfc60c'],
        'Illuminate\Http\Request' => ['76a0e8fd401b995f9bdd1ef73381bbd89e0bd30c55ab6752474d26f4b6af22b8', 'b588e38f63b4050aeb78e8d0ba90bd5adebba883f5c7391153e457c34e73175d'],
        'Illuminate\Support\Collection' => ['0ec2569624f63c1693bb50a46a50a48263a2b8b92740d09355fd4e45090a840b', '5ee783ce423ed9f249878231d438049efec33f23ce99fb97b1695a1ee510108b'],
        'Illuminate\Support\Traits\EnumeratesValues' => ['591e3ad2dc361d086d38ce362707919bbb0565a784f5234fe89bfc7855716e0b', '594ad51a08959a8a5fa8276ed0daed2acc3e24fc8ba7365fc0a53a1c7e4e6c31'],
        'Illuminate\Support\Arr' => ['9da6dc4a87f77d70a3cb5f341ff712954ef7490fb8b28a45504ac37e80e819ed', 'f7bed29371936e33832d8ee6cc0f1cc31b44c33b22480a9db07446cf179b7a03'],
        'Illuminate\Support\Str' => ['007c2964dcc5209ef24f85e58125237665dfc8cd92fb047d63b298288117ff62', '4c9bd077de3fa26d279cdfb71878d9b1a21fed2676c584be4018033f95d4364a'],
    ];

    private const HELPERS = ['is_array', 'func_num_args', 'array_any', 'Traits\is_null', 'Traits\is_scalar', 'Traits\is_string', 'Traits\is_callable'];

    public function compile(string $root, bool $stockHelpers): array
    {
        $empty = ['files' => [], 'map' => []];
        if (! $stockHelpers) {
            return $empty;
        }
        try {
            $definitions = [];
            $cold = $checks = $helpers = [];
            foreach (self::SDK as $name => $hashes) {
                $class = new ReflectionClass($name);
                $source = $class->getFileName();
                if ($class->getName() !== $name || $source === false || ! is_file($source) || ! in_array(Syntax::digest($source), $hashes, true)) {
                    throw new LogicException('Unsupported CORS dependency: '.$name);
                }
                if ($name === 'Illuminate\Support\Collection' && $class->hasMethod('__destruct')) {
                    throw new LogicException('CORS collections require inert destruction.');
                }
                Metadata::useClass($class);
                if ($name === self::MIDDLEWARE) {
                    $file = $source;

                    continue;
                }
                $definitions += Definition::of($class, $root);
                if (! $class->isTrait()) {
                    $cold[] = '\\class_exists('.var_export($name, true).', false)';
                    $checks[] = '\\Elide\\Runtime\\DefinitionPlan::accepts('.var_export($name, true).', $__elideCorsDefinitions)';
                }
            }
            foreach (self::HELPERS as $suffix) {
                $name = 'Illuminate\\Support\\'.$suffix;
                $global = basename(str_replace('\\', '/', $suffix));
                if (function_exists($name) || ! function_exists($global) || ! (new ReflectionFunction($global))->isInternal()) {
                    throw new LogicException('CORS collections require native helper binding: '.$name);
                }
                $helpers[] = '! \\function_exists('.var_export($name, true).')';
                $checks[] = '\\function_exists('.var_export($global, true).') && (new \\ReflectionFunction('.var_export($global, true).'))->isInternal()';
            }
            $prefix = 'static $__elideCorsReady, $__elideCorsDefinitions = '.var_export($definitions, true).'; '
                .'$__elideCors = $paths !== [] && $this::class === self::class && $request::class === Request::class'
                .' && ($__elideCorsReady ??= ('.implode(' && ', $cold).' ? '.implode(' && ', $checks).' : null)) === true'
                .' && '.implode(' && ', $helpers).'; ';
            $source = MethodBodySource::render($file, self::MIDDLEWARE, insertions: ['hasMatchingPath' => [1 => $prefix]]);
            $native = '$request->fullUrlIs($path) || $request->is($path)';
            // Keep both native URL reads and both Str::is calls in their original short-circuit order.
            $source = str_replace($native, '$__elideCors && \\is_string($path) ? (\\Illuminate\\Support\\Str::is($path, $request->fullUrl()) || \\Illuminate\\Support\\Str::is($path, $request->decodedPath())) : ('.$native.')', $source, $count);
            if ($count !== 1) {
                throw new LogicException('Ambiguous CORS match site.');
            }
            $original = str_starts_with($file, $root.'/') ? ['project' => substr($file, strlen($root) + 1)] : ['external' => $file];
            $path = 'framework/HandleCors.php';
            $this->diagnostics[] = new Diagnostic('cors-paths', 'compiled', self::MIDDLEWARE.'::hasMatchingPath', 'Singleton string patterns retain live request URLs, decoded paths, host rules and native wildcard matching.');

            return ['files' => [$path => $source], 'map' => [self::MIDDLEWARE => ['file' => $path, 'original' => $original, 'allow_loaded' => true]]];
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('cors-paths', 'fallback', self::MIDDLEWARE.'::hasMatchingPath', $error->getMessage());

            return $empty;
        }
    }
}
