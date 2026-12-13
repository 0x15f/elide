<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\RouterMiddlewareCompiler;
use Elide\Support\Filesystem;

$root = sys_get_temp_dir().'/elide-router-middleware-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
try {
    $compiler = new RouterMiddlewareCompiler;
    $overlay = $compiler->compile($root, true);
    $specialized = isset($overlay['files']['framework/Router.php']);
    if (! $specialized) {
        throw new RuntimeException('Router middleware shortcut did not compile: '.json_encode($compiler->diagnostics));
    }
    if ((new RouterMiddlewareCompiler)->compile($root, false) !== ['files' => [], 'map' => []]) {
        throw new RuntimeException('Dynamic-helper mode unexpectedly specialized middleware resolution.');
    }
    $trivialSort = $specialized && str_contains($overlay['files']['framework/Router.php'], '$__elideTrivialSort');
    foreach ($overlay['files'] as $file => $contents) {
        if ($trivialSort) {
            // Count actual returns only in the isolated test overlay.
            $contents = str_replace('return $elideNames;', '++$GLOBALS["trivialHits"]; return $elideNames;', $contents, $count);
            if ($count !== 1) {
                throw new RuntimeException('Expected one trivial sort branch.');
            }
        }
        Filesystem::write($root.'/'.$file, $contents);
    }
    Filesystem::write($root.'/map.php', '<?php return '.var_export($overlay['map'], true).';');
    Filesystem::write($root.'/child.php', '<?php require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).'; $specialized = '.var_export($specialized, true).'; $trivialSort = '.var_export($trivialSort, true).';'.<<<'PHP'

$compiled = str_starts_with($argv[1], 'compiled');
$substitute = str_ends_with($argv[1], '-substitute');
$trivialHits = 0;
$sortCalls = 0;
$helperCalls = 0;
$collectionHelper = false;
foreach ([
    'trait' => ['Illuminate\\Support\\Traits', 'is_scalar'],
    'traitnull' => ['Illuminate\\Support\\Traits', 'is_null'],
    'array' => ['Illuminate\\Support', 'is_array'],
] as $mode => [$namespace, $function]) {
    if (! str_ends_with($argv[1], '-'.$mode)) { continue; }
    $collectionHelper = true;
    eval('namespace '.$namespace.'; function '.$function.'($value) { ++$GLOBALS["helperCalls"]; return \\'.$function.'($value); }');
}
$sortSubstitute = str_ends_with($argv[1], '-sort');
$helper = str_ends_with($argv[1], '-helper');
$searchHelper = str_ends_with($argv[1], '-search');
$lateHelper = str_ends_with($argv[1], '-late');
$declareSearch = static function () {
    eval('namespace Illuminate\\Routing; function array_search($needle, $haystack) { ++$GLOBALS["helperCalls"]; return \\array_search($needle, $haystack); }');
};
if ($searchHelper) { $declareSearch(); }
if ($sortSubstitute) { eval('namespace Illuminate\\Routing; class SortedMiddleware extends \\Illuminate\\Support\\Collection { public function __construct(array $priorityMap, $middlewares) { ++$GLOBALS["sortCalls"]; parent::__construct($middlewares); } }'); }
if ($helper) { eval('namespace Illuminate\\Routing; function class_implements($name) { ++$GLOBALS["helperCalls"]; return \\class_implements($name); }'); }
if ($substitute) { eval('namespace Illuminate\\Routing; class MiddlewareNameResolver { public static array $calls = []; public static function resolve($name, $map, $groups) { self::$calls[] = is_string($name) ? $name : \'closure\'; return $name; } }'); }
if ($compiled) { \Elide\Runtime\FrameworkOverlay::install(require __DIR__.'/map.php', __DIR__); }
$loads = [];
spl_autoload_register(static function ($class) use (&$loads) {
    if (in_array($class, ['Illuminate\\Support\\Collection', 'Illuminate\\Support\\Arr', 'Illuminate\\Routing\\MiddlewareNameResolver', 'Illuminate\\Routing\\SortedMiddleware', 'RouterMissing'], true)) { $loads[] = $class; }
}, true, true);
interface RouterPriority {}
class RouterFirst implements RouterPriority {}
class RouterSecond extends RouterFirst {}
class RouterThird {}
$router = new \Illuminate\Routing\Router(new \Illuminate\Events\Dispatcher(new \Illuminate\Container\Container));
$results = [];
$normalize = static fn ($values) => array_map(static fn ($value) => $value instanceof Closure ? 'closure' : $value, $values);
$check = static function ($middleware, $excluded = []) use ($router, &$results, $normalize) {
    $results[] = $normalize($router->resolveMiddleware($middleware, $excluded));
};
$check([RouterFirst::class.':2']); // Cold dependencies must preserve native load order.
$check([RouterFirst::class.':2']); // Warm shortcut.
$eligible = $compiled && $trivialSort && ! $collectionHelper && ! $helper && ! $sortSubstitute && ! $substitute && ! $searchHelper;
if ($trivialHits !== (int) $eligible) {
    throw new RuntimeException('Unexpected singleton sort eligibility.');
}
if ($collectionHelper && $helperCalls === 0) {
    throw new RuntimeException('Collection helper override was not exercised.');
}
if ($lateHelper) { $declareSearch(); }
$router->middlewarePriority = ['first' => RouterFirst::class, 'second' => RouterPriority::class];
$check([RouterFirst::class.':2']); // array_search returns a string key.
$check(['\\'.RouterSecond::class.':one,two']); // Interface priority on a loaded class.
if ($trivialHits !== (int) $eligible + 2 * (int) ($eligible && ! $lateHelper)) {
    throw new RuntimeException('Unexpected singleton behavior after live helper or priority changes.');
}
if ($searchHelper && $helperCalls === 0) {
    throw new RuntimeException('Sorting bypassed a live array_search helper.');
}
class RouterPriorityValue {
    public static int $calls = 0;
    public function __toString(): string { ++self::$calls; return RouterThird::class; }
}
$router->middlewarePriority = [new RouterPriorityValue];
$check([RouterFirst::class]);
if (! $sortSubstitute && RouterPriorityValue::$calls === 0) {
    throw new RuntimeException('Sorting skipped a stringable priority comparison.');
}
$results[] = RouterPriorityValue::$calls;
$beforeEmpty = RouterPriorityValue::$calls;
$check([]);
if (RouterPriorityValue::$calls !== $beforeEmpty) {
    throw new RuntimeException('Empty middleware unexpectedly compared priorities.');
}
$router->middlewarePriority = null;
foreach ([[], [RouterFirst::class]] as $input) {
    try {
        $check($input);
        throw new RuntimeException('Invalid priority storage bypassed the native constructor.');
    } catch (TypeError $error) {
        $results[] = $error::class;
    }
}
$router->middlewarePriority = [];
$check([]);
$check(['key' => RouterFirst::class, 9 => RouterThird::class, 10 => RouterFirst::class]);
$check([RouterFirst::class.':', RouterFirst::class.':1,2', '\\'.RouterFirst::class]);
$router->middlewarePriority = [RouterThird::class, RouterPriority::class];
$check([RouterSecond::class, RouterThird::class]);
$router->middlewarePriority = [RouterPriority::class, RouterThird::class];
$check([RouterThird::class, RouterSecond::class]);
$router->aliasMiddleware(RouterFirst::class, RouterThird::class);
$check([RouterFirst::class.':2']);
$router->aliasMiddleware(RouterFirst::class, RouterSecond::class);
$check([RouterFirst::class]);
$router->aliasMiddleware(RouterFirst::class, null);
$check([RouterFirst::class]);
$closure = static fn ($request, $next) => $next($request);
$router->aliasMiddleware('inline', $closure);
$check(['inline', $closure]);
$router->middlewareGroup('inner', [RouterThird::class]);
$router->middlewareGroup('outer', ['inner', RouterFirst::class.':3']);
$check(['outer']);
$router->middlewareGroup('outer', [RouterSecond::class]);
$check(['outer']);
$check([RouterSecond::class, RouterThird::class], [RouterFirst::class]);
$check([RouterSecond::class, RouterThird::class], [RouterThird::class]);
$check(['RouterMissing']);
$name = RouterThird::class;
$input = [&$name];
$output = $router->resolveMiddleware($input);
$name = RouterSecond::class;
$results[] = $output; // Native map/flatten detaches input references.
class RouterMappings extends ArrayObject {
    public static array $reads = [];
    public function offsetExists(mixed $key): bool { self::$reads[] = ['exists', $key]; return parent::offsetExists($key); }
    public function offsetGet(mixed $key): mixed { self::$reads[] = ['get', $key]; return parent::offsetGet($key); }
}
$aliases = new ReflectionProperty($router, 'middleware');
$groups = new ReflectionProperty($router, 'middlewareGroups');
$aliases->setValue($router, new RouterMappings([RouterFirst::class => RouterThird::class]));
$groups->setValue($router, new RouterMappings([]));
$check([RouterFirst::class]);
$results[] = RouterMappings::$reads;
$aliases->setValue($router, []);
$groups->setValue($router, []);
class RouterCustom extends \Illuminate\Routing\Router {
    public array $calls = [];
    protected function sortMiddleware(\Illuminate\Support\Collection $middlewares) { $this->calls[] = $middlewares->all(); return parent::sortMiddleware($middlewares); }
}
$custom = new RouterCustom(new \Illuminate\Events\Dispatcher(new \Illuminate\Container\Container));
$results[] = $custom->resolveMiddleware([RouterFirst::class]);
$results[] = $custom->calls;
if ($compiled && $specialized) {
    $accepted = new ReflectionProperty(\Illuminate\Routing\Router::class, '__elideMiddlewareDependencies');
    if ($accepted->getValue() !== ($collectionHelper ? null : ! $substitute)) { throw new RuntimeException('Warm shortcut dependency guard never accepted.'); }
    if ((new ReflectionClass(\Illuminate\Routing\Router::class))->getFileName() !== __DIR__.'/framework/Router.php') { throw new RuntimeException('Router overlay was not active.'); }
}
echo json_encode([$results, $loads, $sortCalls, $helperCalls, $substitute ? \Illuminate\Routing\MiddlewareNameResolver::$calls : []], JSON_THROW_ON_ERROR);
PHP);
    $outputs = [];
    $modes = [];
    foreach (['', '-substitute', '-helper', '-sort', '-trait', '-traitnull', '-array', '-search', '-late'] as $suffix) {
        $modes[] = 'native'.$suffix;
        $modes[] = 'compiled'.$suffix;
    }
    foreach ($modes as $mode) {
        $process = proc_open([PHP_BINARY, $root.'/child.php', $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0 || $error !== '') {
            throw new RuntimeException('Router middleware child failed: '.$output.$error);
        }
        $outputs[] = $output;
    }
    foreach (array_chunk($outputs, 2) as [$native, $compiled]) {
        if ($native !== $compiled) {
            throw new RuntimeException('Router middleware differential mismatch: '.json_encode([$native, $compiled]));
        }
    }
    echo "PASS: router middleware aliases, groups, exclusions, closures, priorities, duplicates, references, subclasses and cold autoload order.\n";
} finally {
    Filesystem::remove($root);
}
