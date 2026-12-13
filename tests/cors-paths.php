<?php

declare(strict_types=1);

use Elide\Compiler\CorsPathCompiler;
use Elide\Runtime\FrameworkOverlay;
use Elide\Support\Filesystem;
use Fruitcake\Cors\CorsService;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

require_once dirname(__DIR__).'/vendor/autoload.php';

if (isset($argv[1])) {
    [, $mode, $root, $case] = $argv;
    $counter = 0;
    $calls = 0;
    $declare = static function (): void {
        eval('namespace Illuminate\\Support; function array_any(array $items, callable $callback): bool { ++$GLOBALS["calls"]; return \\array_any($items, $callback); }');
    };
    if ($case === 'helper') {
        $declare();
    } elseif ($case === 'preloaded') {
        class_exists(HandleCors::class);
    } elseif ($case === 'substitute') {
        require $root.'/Collection.php';
    }
    if ($mode !== 'native') {
        FrameworkOverlay::install(require $root.'/map.php', $root.'/'.$mode);
    }
    $config = new Repository;
    $app = new Container;
    $app->instance('config', $config);
    $middleware = new HandleCors($app, new CorsService);
    $method = new ReflectionMethod($middleware, 'hasMatchingPath');
    $match = $method->getClosure($middleware);
    $loaded = $mode !== 'native' && $case !== 'preloaded';
    if (($method->getFileName() === $root.'/'.$mode.'/framework/HandleCors.php') !== $loaded) {
        throw new RuntimeException('Unexpected loaded middleware source.');
    }
    $output = [];
    $request = Request::create('https://example.test/bench', 'POST');
    $config->set('cors.paths', ['api/*', 'sanctum/csrf-cookie']);
    $loads = [];
    spl_autoload_register(static function (string $name) use (&$loads) {
        if (in_array($name, [Collection::class, Arr::class, Str::class], true)) {
            $loads[] = $name;
        }
    }, true, true);
    $output[] = $match($request);
    $output[] = $loads;
    $counter = 0;
    $output[] = $match($request);
    $fast = $mode === 'counted' && in_array($case, ['normal', 'late'], true);
    if ($counter !== ($fast ? 2 : 0)) {
        throw new RuntimeException('Unexpected warm CORS branch count: '.$counter);
    }
    $counter = 0;
    if ($case === 'late') {
        $declare();
    }
    $output[] = $match($request);
    if ($counter !== ($fast && $case !== 'late' ? 2 : 0)) {
        throw new RuntimeException('Late helper binding missed.');
    }
    foreach ([
        ['https://example.test/', ['/']],
        ['https://example.test/api/one', ['api/*']],
        ['https://example.test/other', ['api/*', '*']],
        ['https://example.test/api%2Fone?q=123', ['/api/one/']],
        ['https://example.test/api/one?b=2&a=1', ['https://example.test/api/one?a=1&b=2']],
        ['https://example.test/%FF', ['invalid', '*x']],
        ['https://example.test/ignored', []],
        ['https://example.test/one', ['example.test' => ['one'], 'ignored']],
        ['https://example.test/one', ['example.test' => ['ignored'], 'one']],
        ['https://example.test/one', ['example.test' => [[]]]],
    ] as [$url, $paths]) {
        $config->set('cors.paths', $paths);
        try {
            $output[] = [$match(Request::create($url)), preg_last_error()];
        } catch (Throwable $error) {
            $output[] = [$error::class, $error->getMessage()];
        }
    }
    $counter = 0;
    $config->set('cors.paths', ['none', 'bench']);
    $custom = new class extends Request
    {
        public array $observed = [];

        public function fullUrlIs(...$patterns)
        {
            $this->observed[] = ['url', $patterns];

            return false;
        }

        public function is(...$patterns)
        {
            $this->observed[] = ['path', $patterns];

            return true;
        }
    };
    $output[] = [$match($custom), $custom->observed];
    $subclass = new class($app, new CorsService) extends HandleCors {};
    $output[] = $method->invoke($subclass, $request);
    if ($counter !== 0) {
        throw new RuntimeException('Subclass bypassed native path.');
    }
    $config->set('cors', ['paths' => ['api/*'], 'allowed_methods' => ['*'], 'allowed_origins' => ['*'], 'allowed_headers' => ['*']]);
    foreach (['OPTIONS', 'GET'] as $verb) {
        $response = $middleware->handle(Request::create('/api/one', $verb, server: ['HTTP_ORIGIN' => 'https://other.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET']), static fn () => new Response('pass'));
        $output[] = [$response->getStatusCode(), $response->getContent(), $response->headers->get('Access-Control-Allow-Origin'), $response->headers->get('Vary')];
    }
    $before = $counter;
    HandleCors::skipWhen(static fn () => true);
    $output[] = $middleware->handle($request, static fn () => 'skipped');
    HandleCors::flushState();
    if ($counter !== $before) {
        throw new RuntimeException('Skip callback was ignored.');
    }
    echo json_encode([$output, $calls], JSON_THROW_ON_ERROR);
    exit;
}

$root = sys_get_temp_dir().'/elide-cors-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
try {
    $compiler = new CorsPathCompiler;
    if ($compiler->compile($root, false) !== ['files' => [], 'map' => []]) {
        throw new RuntimeException('CORS requires stock helper binding.');
    }
    $overlay = $compiler->compile($root, true);
    $source = $overlay['files']['framework/HandleCors.php'] ?? null;
    if ($source === null) {
        if (in_array(Application::VERSION, ['12.77.0', '13.46.0'], true)) {
            throw new RuntimeException('Expected the reviewed CORS protocol: '.json_encode($compiler->diagnostics));
        }
        echo "SKIP: unreviewed CORS protocol.\n";

        return;
    }
    Filesystem::write($root.'/compiled/framework/HandleCors.php', $source);
    $probe = str_replace('$__elideCors && \\is_string($path) ?', '$__elideCors && \\is_string($path) && ++$GLOBALS["counter"] ?', $source, $count);
    if ($count !== 1) {
        throw new RuntimeException('Expected one CORS match site.');
    }
    Filesystem::write($root.'/counted/framework/HandleCors.php', $probe);
    Filesystem::write($root.'/Collection.php', file_get_contents((new ReflectionClass(Collection::class))->getFileName()));
    Filesystem::write($root.'/map.php', '<?php return '.var_export($overlay['map'], true).';');
    foreach (['normal', 'preloaded', 'substitute', 'helper', 'late'] as $case) {
        $outputs = [];
        foreach (['native', 'compiled', 'counted'] as $mode) {
            $command = [PHP_BINARY, '-d', 'opcache.file_update_protection=0'];
            foreach (['opcache.enable_cli', 'opcache.jit', 'opcache.jit_buffer_size'] as $setting) {
                $command[] = '-d';
                $command[] = $setting.'='.ini_get($setting);
            }
            $worker = proc_open([...$command, __FILE__, $mode, $root, $case], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $outputs[$mode] = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($worker) !== 0 || $err !== '' || $outputs[$mode] === '') {
                throw new RuntimeException("CORS child failed $mode/$case ".$err.$outputs[$mode]);
            }
        }
        if (count(array_unique($outputs)) !== 1) {
            throw new RuntimeException('CORS differential mismatch: '.json_encode($outputs));
        }
    }
    echo "PASS: CORS path matching, warm singleton hits, live hosts, preflight, wildcard, PCRE, preloaded and helper fallbacks.\n";
} finally {
    Filesystem::remove($root);
}
