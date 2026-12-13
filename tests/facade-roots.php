<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\FacadeCompiler;
use Elide\Compiler\FacadeRootRecipe;
use Elide\Support\Filesystem;
use Illuminate\Support\Facades\Facade;
use PhpParser\PrettyPrinter\Standard;

if (! FacadeRootRecipe::supported()) {
    echo "PASS: unsupported facade root protocol declined.\n";
    exit;
}
$root = sys_get_temp_dir().'/elide-facade-roots-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
try {
    Filesystem::write($root.'/Fixture.php', <<<'SOURCE'
<?php
namespace FacadeRootsFixture;
class Warm extends \Illuminate\Support\Facades\Facade {
    protected static function getFacadeAccessor() { return 'sample'; }
}
// The reflected alias points at the same lines as a different class's accessor.
trait AccessorSource { protected static function key() { return 'sample'; } } class Neighbor { protected static function getFacadeAccessor() { return '1'; } }
class Aliased extends Warm {
    use AccessorSource { key as getFacadeAccessor; }
}
class Child extends Warm {}
class Typed extends Warm {
    protected static function getFacadeAccessor(): string { return 'sample'; }
}
class Legacy extends Warm {
    #[\Deprecated('Use Typed')] protected static function getFacadeAccessor(): string { return 'sample'; }
}
class Coerced extends Warm {
    protected static function getFacadeAccessor(): bool { return 'sample'; }
}
class ByReference extends Warm {
    protected static function &getFacadeAccessor() { return 'sample'; }
}
class DefaultArgument extends Warm {
    protected static function getFacadeAccessor($unused = Missing::VALUE) { return 'sample'; }
}
class Uncached extends Warm { protected static $cached = false; }
class Dynamic extends Warm {
    protected static function getFacadeAccessor() { $GLOBALS['effects'][] = 'accessor'; return 'sample'; }
}
class RootOverride extends Warm {
    public static function getFacadeRoot() { $GLOBALS['effects'][] = 'root'; return parent::getFacadeRoot(); }
}
class ResolveOverride extends Warm {
    protected static function resolveFacadeInstance($name) { $GLOBALS['effects'][] = 'resolve'; return parent::resolveFacadeInstance($name); }
}
class Target {
    public function greet($value = '!') {
        $frame = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1];
        return [$value, $frame['class'], $frame['function']];
    }
    public function __call($name, $args) { return [$name, $args]; }
}
SOURCE);
    require $root.'/Fixture.php';
    $classes = ['Warm', 'Uncached', 'Typed', 'Aliased', 'Legacy', 'Coerced', 'ByReference', 'DefaultArgument', 'Dynamic', 'RootOverride', 'ResolveOverride'];
    $classes = array_map(static fn ($name) => 'FacadeRootsFixture\\'.$name, $classes);
    $statements = FacadeRootRecipe::statements($classes, $root);
    if (count($statements) !== 2) {
        throw new RuntimeException('No warm facade recipe emitted.');
    }
    $emitted = (new Standard)->prettyPrint($statements);
    foreach (['Aliased', 'Legacy', 'Coerced', 'ByReference', 'DefaultArgument', 'Dynamic', 'RootOverride', 'ResolveOverride'] as $excluded) {
        if (str_contains($emitted, var_export('FacadeRootsFixture\\'.$excluded, true).' =>')) {
            throw new RuntimeException('Custom facade resolution was optimized: '.$excluded);
        }
    }
    $reflection = new ReflectionMethod(Facade::class, '__callStatic');
    $proxies = [];
    foreach ($classes as $class) {
        $proxies[$class] = ['class' => $class, 'methods' => ['greet' => true, 'unknown' => true]];
    }
    $compiled = (new FacadeCompiler)->compile($proxies, $root);
    $source = $compiled['files']['framework/Facade.php'] ?? '';
    if (! str_contains($source, '$__elideFacadeRoots')) {
        throw new RuntimeException('Facade compiler did not integrate warm-root lookup.');
    }
    Filesystem::write($root.'/Facade.php', $source);
    Filesystem::write($root.'/Substituted.php', file_get_contents($root.'/Fixture.php'));
    Filesystem::write($root.'/run.php', '<?php require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';'.
        'if ($argv[1] === "compiled") { require __DIR__."/Facade.php"; \\Elide\\Runtime\\DefinitionPlan::framework('.var_export($reflection->getFileName(), true).', __DIR__."/Facade.php"); }'.<<<'SOURCE'
\Elide\Runtime\DefinitionPlan::sources([], __DIR__, __DIR__);
require __DIR__.($argv[2] === 'substituted' ? '/Substituted.php' : '/Fixture.php');
$GLOBALS['effects'] = [];
if ($argv[2] === 'disabled' || $argv[2] === 'redefined') {
    if ($argv[2] === 'redefined') {
        function is_array(mixed $value): bool {
            throw new RuntimeException('Userland is_array called by warm facade lookup.');
        }
    }
    \FacadeRootsFixture\Warm::swap(new \FacadeRootsFixture\Target);
    echo json_encode(\FacadeRootsFixture\Warm::greet(), JSON_THROW_ON_ERROR);
    exit;
}
$app = new \Illuminate\Container\Container;
$app->bind('sample', function () { $GLOBALS['effects'][] = 'factory'; return new \FacadeRootsFixture\Target; });
\Illuminate\Support\Facades\Facade::setFacadeApplication($app);
\Illuminate\Support\Facades\Facade::clearResolvedInstances();
function callFacade($class, $method = 'greet', $args = ['value' => 'hello']) {
    try { return ['ok', $class::$method(...$args)]; }
    catch (Throwable $e) { return ['error', $e::class, $e->getMessage()]; }
}
$out = [];
foreach ([\FacadeRootsFixture\Warm::class, \FacadeRootsFixture\Uncached::class, \FacadeRootsFixture\Dynamic::class, \FacadeRootsFixture\RootOverride::class, \FacadeRootsFixture\ResolveOverride::class, \FacadeRootsFixture\Child::class] as $class) {
    \Illuminate\Support\Facades\Facade::clearResolvedInstances();
    $out[] = callFacade($class);
    $out[] = callFacade($class);
    $out[] = callFacade($class, 'unknown', ['name' => 3]);
    \FacadeRootsFixture\Warm::swap(new \FacadeRootsFixture\Target);
    $out[] = callFacade($class);
    \FacadeRootsFixture\Warm::clearResolvedInstance();
    $out[] = callFacade($class);
}
// Start each request with a fresh app. A different facade warms the shared key first.
set_error_handler(static function (int $code) { $GLOBALS['effects'][] = $code; return true; });
for ($request = 1; $request <= 2; $request++) {
    $sandbox = new \Illuminate\Container\Container;
    $sandbox->instance('sample', new \FacadeRootsFixture\Target);
    $sandbox->instance('1', new class($request) {
        public function __construct(private int $id) {}
        public function greet($value) { return [$value, $this->id]; }
    });
    \Illuminate\Support\Facades\Facade::clearResolvedInstances();
    \Illuminate\Support\Facades\Facade::setFacadeApplication($sandbox);
    $out[] = callFacade(\FacadeRootsFixture\Typed::class);
    $out[] = callFacade(\FacadeRootsFixture\Legacy::class);
    $out[] = callFacade(\FacadeRootsFixture\Coerced::class);
    $out[] = callFacade(\FacadeRootsFixture\Aliased::class);
    $out[] = callFacade(\FacadeRootsFixture\ByReference::class);
    $out[] = callFacade(\FacadeRootsFixture\DefaultArgument::class);
}
restore_error_handler();
$cache = new ReflectionProperty(\Illuminate\Support\Facades\Facade::class, 'resolvedInstance');
foreach ([false, null, 'truthy', 0] as $value) {
    $cache->setValue(null, ['sample' => $value]);
    $out[] = callFacade(\FacadeRootsFixture\Warm::class);
}
$cache->setValue(null, new class implements ArrayAccess {
    public function offsetExists($key): bool { $GLOBALS['effects'][] = ['exists', $key]; return true; }
    public function offsetGet($key): mixed { $GLOBALS['effects'][] = ['get', $key]; return new \FacadeRootsFixture\Target; }
    public function offsetSet($key, $value): void { throw new RuntimeException('Unexpected write'); }
    public function offsetUnset($key): void { throw new RuntimeException('Unexpected unset'); }
});
$out[] = callFacade(\FacadeRootsFixture\Warm::class);
$out[] = callFacade(\FacadeRootsFixture\Warm::class);
$cache->setValue(null, []);
\Illuminate\Support\Facades\Facade::setFacadeApplication(null);
$out[] = callFacade(\FacadeRootsFixture\Warm::class);
if ($argv[1] === 'compiled') {
    $proofs = (new ReflectionMethod(\Illuminate\Support\Facades\Facade::class, '__callStatic'))->getStaticVariables()['__elideFacadeRoots'];
    $expected = $argv[2] !== 'substituted';
    foreach ([\FacadeRootsFixture\Warm::class, \FacadeRootsFixture\Uncached::class, \FacadeRootsFixture\Typed::class] as $eligible) {
        if (($proofs[$eligible] ?? null) !== $expected) {
            throw new RuntimeException('Warm facade definition proof was not exercised: '.$eligible);
        }
    }
    foreach ([
        \FacadeRootsFixture\Aliased::class, \FacadeRootsFixture\Legacy::class, \FacadeRootsFixture\Coerced::class, \FacadeRootsFixture\ByReference::class,
        \FacadeRootsFixture\DefaultArgument::class, \FacadeRootsFixture\Dynamic::class, \FacadeRootsFixture\RootOverride::class,
        \FacadeRootsFixture\ResolveOverride::class, \FacadeRootsFixture\Child::class,
    ] as $excluded) {
        if (array_key_exists($excluded, $proofs)) { throw new RuntimeException('Unknown/custom facade entered the fast path.'); }
    }
}
echo json_encode([$out, $GLOBALS['effects']], JSON_THROW_ON_ERROR);
SOURCE);
    foreach (['ordinary', 'substituted', 'disabled', 'redefined'] as $scenario) {
        $options = in_array($scenario, ['disabled', 'redefined'], true) ? ['-d', 'disable_functions=is_array'] : [];
        $results = [];
        foreach (['native', 'compiled'] as $mode) {
            $process = proc_open([PHP_BINARY, ...$options, $root.'/run.php', $mode, $scenario], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $results[$mode] = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0 || $error !== '') {
                throw new RuntimeException($mode.': '.$error);
            }
        }
        if ($results['native'] !== $results['compiled']) {
            throw new RuntimeException('Warm facade root behavior differs: '.$scenario.' '.json_encode($results));
        }
    }
    echo "PASS: warm facade roots, live cache mutations, uncached/cold roots, custom resolution, subclasses, ArrayAccess effects, scope and substituted definitions.\n";
} finally {
    Filesystem::remove($root);
}
