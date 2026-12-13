<?php

declare(strict_types=1);

use Elide\Compiler\DeferredCallbackCompiler;
use Elide\Runtime\FrameworkOverlay;
use Elide\Support\Filesystem;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Events\Terminating;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Defer\DeferredCallback;
use Illuminate\Support\Defer\DeferredCallbackCollection as Queue;
use Illuminate\Support\Facades\Route;

use function Illuminate\Support\defer;

require_once dirname(__DIR__).'/vendor/autoload.php';

if (($argv[1] ?? null) === 'worker') {
    [,,$arm,$mode,$base] = $argv;
    $GLOBALS['hits'] = $GLOBALS['reads'] = 0;
    $GLOBALS['effects'] = [];
    if ($mode === 'preloaded') {
        class_exists(Queue::class);
    }
    if ($mode === 'different-source') {
        require $base.'/copy.php';
    }
    if ($arm !== 'native') {
        FrameworkOverlay::install(require $base.'/'.$arm.'/map.php', $base.'/'.$arm);
    }
    $method = new ReflectionMethod(Queue::class, 'forgetDuplicates');
    if (($arm !== 'native' && $mode !== 'preloaded') !== ($method->getFileName() === $base.'/'.$arm.'/framework/DeferredCallbackCollection.php')) {
        throw new RuntimeException('Unexpected deferred queue owner.');
    }
    $expected = 0;
    if ($mode === 'http') {
        class DeferredFailure extends RuntimeException {}
        $app = Application::configure(basePath: $base)
            ->withRouting(using: static function () {
                Route::get('/ok', static fn () => 'ok');
                Route::get('/bad', static fn () => response('bad', 422));
            })->withMiddleware()->withExceptions(static function ($exceptions) {
                $exceptions->report(static function (DeferredFailure $error) {
                    $GLOBALS['effects'][] = $error->getMessage();
                })->stop();
            })->create();
        $kernel = $app->make(Kernel::class);
        $scopes = new WeakMap;
        $resolved = 0;
        $app->resolving(Queue::class, static function ($queue) use ($scopes, &$resolved) {
            $scopes[$queue] = ++$resolved;
        });
        $app->make('events')->listen(Terminating::class, static function () use (&$step) {
            if ($step === 4) {
                defer(static fn () => $GLOBALS['effects'][] = 'terminating', 'term');
            }
        });
        foreach (['ok', 'ok', 'ok', 'bad', 'ok', 'ok'] as $step => $path) {
            $request = Request::create('/'.$path, server: ['HTTP_ACCEPT' => 'application/json']);
            $response = $kernel->handle($request);
            if ($response->getStatusCode() !== ($path === 'ok' ? 200 : 422) || $response->getContent() !== $path) {
                throw new RuntimeException('Unexpected HTTP response.');
            }
            if ($step === 2) {
                defer(static fn () => $GLOBALS['effects'][] = 'shadowed', 'name');
                defer(static fn () => throw new DeferredFailure('reported'), 'failure');
                defer(static fn () => $GLOBALS['effects'][] = 'last', 'name');
                defer(static fn () => $GLOBALS['effects'][] = 'forgotten', 'forget');
                defer()->forget('forget');
                defer(static function () {
                    $GLOBALS['effects'][] = 'outer';
                    defer(static fn () => $GLOBALS['effects'][] = 'nested', 'nested');
                }, 'outer');
            }
            if ($step === 3) {
                defer(static fn () => $GLOBALS['effects'][] = 'skipped', 'skip');
                defer(static fn () => $GLOBALS['effects'][] = 'always', 'always')->always();
            }
            $kernel->terminate($request, $response);
            if ($resolved !== $step + 1 || count($scopes) !== 1) {
                throw new RuntimeException('Deferred queue not resolved once per scope.');
            }
            $app->forgetScopedInstances();
            if (count($scopes) !== 0) {
                throw new RuntimeException('Deferred queue leaked.');
            }
        }
        $effects = ['reported', 'last', 'outer'];
        if (version_compare(Application::VERSION, '13.0.0', '>=')) {
            $effects[] = 'nested';
        }
        if ($GLOBALS['effects'] !== [...$effects, 'always', 'terminating']) {
            throw new RuntimeException('Unexpected HTTP effects: '.json_encode($GLOBALS['effects']));
        }
        $expected = 2;
    } elseif ($mode === 'direct') {
        $queue = new Queue;
        $queue->invoke();
        $queue[] = new DeferredCallback(static fn () => $GLOBALS['effects'][] = 'ran', 'once');
        $queue->invoke();
        $storage = Closure::bind(static function &($queue) {
            return $queue->callbacks;
        }, null, Queue::class);
        $alias = &$storage($queue);
        $GLOBALS['effects'][] = count($queue);
        $queue[] = new DeferredCallback(static fn () => null, 'next');
        if (array_keys($alias) !== [0]) {
            throw new RuntimeException('Empty callback queue retained stale append index.');
        }
        try {
            $queue->invokeWhen(static fn () => throw new LogicException('predicate'));
        } catch (LogicException $e) {
            $GLOBALS['effects'][] = [$e->getMessage(), $queue->first()->name, $queue[0]->name];
        }
        unset($queue[0]);
        $GLOBALS['effects'][] = isset($queue[0]);
        unset($queue[1]);
        $sub = new class extends Queue
        {
            protected function forgetDuplicates(): static
            {
                $GLOBALS['effects'][] = 'subclass';

                return parent::forgetDuplicates();
            }
        };
        $sub->invoke();
        Closure::bind(static function ($queue) {
            unset($queue->callbacks);
        }, null, Queue::class)($queue);
        try {
            $queue->invoke();
        } catch (Error $e) {
            $GLOBALS['effects'][] = $e->getMessage();
        }
        $expected = 3;
    } else {
        $queue = new Queue;
        if (str_starts_with($mode, 'late-')) {
            $queue->invoke();
            $queue->invoke();
            $expected = 1;
        }
        $helper = str_replace('late-', '', $mode);
        if ($helper === 'constant') {
            define('Illuminate\Support\ARRAY_FILTER_USE_BOTH', ARRAY_FILTER_USE_BOTH);
        } elseif (in_array($helper, ['is_array', 'array_reverse', 'array_filter', 'is_callable'], true)) {
            $namespace = $helper === 'is_callable' ? 'Illuminate\Support\Traits' : 'Illuminate\Support';
            eval('namespace '.$namespace.';function '.$helper.'(...$args){++$GLOBALS["reads"]; return \\'.$helper.'(...$args);}');
        }
        $queue->invoke();
        $queue->invoke();
    }
    if ($GLOBALS['hits'] !== ($arm === 'debug' ? $expected : 0)) {
        throw new RuntimeException('Unexpected deferred shortcut count: '.$GLOBALS['hits']);
    }
    echo json_encode([$GLOBALS['effects'], $GLOBALS['reads'], $method->getStartLine(), $method->getEndLine()], JSON_THROW_ON_ERROR);
    exit;
}

$root = sys_get_temp_dir().'/elide-deferred-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
try {
    $compiler = new DeferredCallbackCompiler;
    if ($compiler->compile($root, false) !== ['files' => [], 'map' => []]) {
        throw new RuntimeException('Uncontracted deferred queue overlay.');
    }
    $overlay = $compiler->compile($root, true);
    $source = $overlay['files']['framework/DeferredCallbackCollection.php'] ?? null;
    if ($source === null) {
        if (in_array(Application::VERSION, ['12.77.0', '13.46.0'], true)) {
            throw new RuntimeException('Reviewed deferred queue source not compiled.');
        }
        echo "SKIP: unreviewed deferred queue source.\n";

        return;
    }
    $debug = str_replace('$this->callbacks = []; return $this;', '++$GLOBALS["hits"]; $this->callbacks = []; return $this;', $source, $count);
    if ($count !== 1) {
        throw new RuntimeException('Missing empty queue shortcut.');
    }
    foreach (['direct' => $source, 'debug' => $debug] as $variant => $contents) {
        Filesystem::write($root.'/'.$variant.'/framework/DeferredCallbackCollection.php', $contents);
        Filesystem::write($root.'/'.$variant.'/map.php', '<?php return '.var_export($overlay['map'], true).';');
    }
    foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs'] as $directory) {
        mkdir($root.'/'.$directory, 0700, true);
    }
    Filesystem::write($root.'/composer.json', '{"name":"synthetic/deferred"}');
    copy((new ReflectionClass(Collection::class))->getFileName(), $root.'/copy.php');
    foreach (['http', 'direct', 'preloaded', 'different-source', 'array_reverse', 'is_array', 'is_callable', 'array_filter', 'late-array_reverse', 'late-is_callable', 'late-constant'] as $case) {
        $outputs = [];
        foreach (['native', 'direct', 'debug'] as $variant) {
            $command = [PHP_BINARY, '-d', 'opcache.file_update_protection=0'];
            foreach (['opcache.enable_cli', 'opcache.jit', 'opcache.jit_buffer_size'] as $setting) {
                $command[] = '-d';
                $command[] = $setting.'='.ini_get($setting);
            }
            $child = proc_open([...$command, __FILE__, 'worker', $variant, $case, $root], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $outputs[$variant] = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($child) !== 0 || $error !== '' || $outputs[$variant] === '') {
                throw new RuntimeException("Deferred child failed $case/$variant ".$error.$outputs[$variant]);
            }
        }
        if (count(array_unique($outputs)) !== 1) {
            throw new RuntimeException('Deferred effect mismatch: '.json_encode($outputs));
        }
    }
    echo "PASS: deferred callback HTTP lifecycle, queue index reset, deduplication, reporting and fallback effects.\n";
} finally {
    Filesystem::remove($root);
}
