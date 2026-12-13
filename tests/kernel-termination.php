<?php

declare(strict_types=1);

use Elide\Compiler\TerminationCompiler;
use Elide\Runtime\FrameworkOverlay;
use Elide\Support\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Kernel;

require_once dirname(__DIR__).'/vendor/autoload.php';

if (($argv[1] ?? null) === 'worker') {
    [,,$arm,$mode,$base] = $argv;
    $GLOBALS['log'] = [];
    $GLOBALS['shortcut'] = 0;
    $GLOBALS['reads'] = 0;
    function declareTerminationHelper(string $helper)
    {
        if (! in_array($helper, ['array_pad', 'explode', 'is_string'], true)) {
            throw new LogicException('Unsupported helper case.');
        }
        eval('namespace Illuminate\\Foundation\\Http;function '.$helper.'(...$arguments) { ++$GLOBALS["reads"];return \\'.$helper.'(...$arguments); }');
    }
    if ($mode === 'preloaded') {
        class_exists(Kernel::class);
    }
    if ($arm !== 'native') {
        FrameworkOverlay::install(require $base.'/'.$arm.'/map.php', $base.'/'.$arm);
    }
    if (in_array($mode, ['array_pad', 'explode', 'is_string'], true)) {
        declareTerminationHelper($mode);
    }
    class CustomTerminationKernel extends Kernel
    {
        protected function parseMiddleware($middleware)
        {
            $GLOBALS['log'][] = ['custom', $middleware];

            return ['custom-'.$middleware, []];
        }
    }
    class TerminationEntry
    {
        public function __construct(public string $name, private object $app)
        {
            $GLOBALS['log'][] = ['new', $name];
        }

        public function __destruct()
        {
            $GLOBALS['log'][] = ['drop', $this->name];
        }

        public function terminate($request, $response)
        {
            $GLOBALS['log'][] = ['terminate', $this->name, $request->id, $response->id];
            if ($this->name === 'mutate') {
                $this->app->changed = true;
            }
            if ($this->name === 'throw') {
                throw new LogicException('terminate');
            }
        }
    }
    class TerminationWithoutMethod
    {
        public function __construct(public string $name)
        {
            $GLOBALS['log'][] = ['new-silent', $name];
        }

        public function __destruct()
        {
            $GLOBALS['log'][] = ['drop-silent', $this->name];
        }
    }
    class TerminationApplication
    {
        public bool $changed = false;

        public bool $skip = false;

        public int $count = 0;

        public function shouldSkipMiddleware()
        {
            $GLOBALS['log'][] = ['skip', $this->skip];

            return $this->skip;
        }

        public function make($name)
        {
            if (++$this->count === 1 && str_starts_with($GLOBALS['mode'], 'late-')) {
                declareTerminationHelper(substr($GLOBALS['mode'], 5));
            }
            $GLOBALS['log'][] = ['resolve', $name, $this->changed];
            if ($name === 'error') {
                throw new RuntimeException('construction');
            }

            return $name === 'silent' || ($this->changed && $name === 'target') ? new TerminationWithoutMethod($name) : new TerminationEntry($name, $this);
        }
    }
    $app = new TerminationApplication;
    $router = new class
    {
        public array $route = [];

        public function gatherRouteMiddleware($route)
        {
            $GLOBALS['log'][] = ['gather', $route->id];

            return $this->route;
        }
    };
    $request = new class
    {
        public int $id = 1;

        public function route()
        {
            $this->id++;

            return $this;
        }
    };
    $response = (object) ['id' => 99];
    foreach (($mode === 'subclass' ? [CustomTerminationKernel::class, Kernel::class, CustomTerminationKernel::class] : [Kernel::class]) as $name) {
        $r = new ReflectionClass($name);
        $kernel = $r->newInstanceWithoutConstructor();
        $r->getProperty('app')->setValue($kernel, $app);
        $r->getProperty('router')->setValue($kernel, $router);
        $calls = [
            [[], []],
            [['A', 'B', 'silent', 'foo :bar:baz,bat', '\Outer', 'mutate', 'target', 'same', 'same'], ['q' => 'Head', 'a' => ':odd', 'stop' => null]],
            [['m', 'B:', 'C::', 'D:1,2', '', false, [], 'a' => 'override', 'n' => new stdClass], ['a' => 'skip']],
            [['error', 'after'], ['silent']],
            [['throw', 'after'], ['silent']],
            [['two', 'three'], ['one']],
        ];
        foreach ($calls as [$global,$route]) {
            $r->getProperty('middleware')->setValue($kernel, $global);
            $router->route = $route;
            try {
                $r->getMethod('terminateMiddleware')->invoke($kernel, $request, $response);
            } catch (Throwable $error) {
                $GLOBALS['log'][] = [$error::class, $error->getMessage()];
            }
        }
        $app->skip = true;
        $r->getMethod('terminateMiddleware')->invoke($kernel, $request, $response);
        $app->skip = false;
    }
    $method = new ReflectionMethod(Kernel::class, 'terminateMiddleware');

    $owned = str_starts_with($method->getFileName(), $base.'/');
    if ($owned !== ($arm !== 'native' && $mode !== 'preloaded')) {
        throw new RuntimeException('Unexpected kernel owner.');
    }
    $expected = match ($mode) {
        'normal','subclass' => 18,
        'late-array_pad','late-explode','late-is_string' => 8,
        default => 0,
    };
    if ($GLOBALS['shortcut'] !== ($arm === 'debug' ? $expected : 0)) {
        throw new RuntimeException('Unexpected termination shortcut count.');
    }
    echo json_encode([$GLOBALS['reads'], $GLOBALS['log'], $method->getStartLine(), $method->getEndLine()], JSON_THROW_ON_ERROR);
    exit;
}

$root = sys_get_temp_dir().'/elide-kernel-termination-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
try {
    $compiler = new TerminationCompiler;
    if ($compiler->compile($root, false) !== ['files' => [], 'map' => []]) {
        throw new RuntimeException('Uncontracted kernel overlay.');
    }
    $overlay = $compiler->compile($root, true);
    $source = $overlay['files']['framework/HttpKernel.php'] ?? null;
    if ($source === null) {
        if (in_array(Application::VERSION, ['12.77.0', '13.46.0'], true)) {
            throw new RuntimeException('Reviewed kernel source not compiled.');
        }
        echo "SKIP: unreviewed HTTP kernel source.\n";

        return;
    }
    $debug = str_replace('$name = $middleware;', '++$GLOBALS["shortcut"]; $name = $middleware;', $source, $count);
    if ($count !== 1) {
        throw new RuntimeException('Missing plain middleware shortcut.');
    }
    foreach (['direct' => $source, 'debug' => $debug] as $variant => $contents) {
        Filesystem::write($root.'/'.$variant.'/framework/HttpKernel.php', $contents);
        Filesystem::write($root.'/'.$variant.'/map.php', '<?php return '.var_export($overlay['map'], true).';');
    }
    foreach (['normal', 'subclass', 'preloaded', 'array_pad', 'explode', 'is_string', 'late-array_pad', 'late-explode', 'late-is_string'] as $case) {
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
                throw new RuntimeException("Termination child failed $case/$variant ".$error.$outputs[$variant]);
            }
        }
        if (count(array_unique($outputs)) !== 1) {
            throw new RuntimeException('Termination effect mismatch: '.json_encode($outputs));
        }
    }
    echo "PASS: HTTP termination gathers, constructors, rebinding, disposal, exceptions, parser overrides and late helper binding.\n";
} finally {
    Filesystem::remove($root);
}
