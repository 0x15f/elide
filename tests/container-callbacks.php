<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use ContainerCallbackFixture\Constructed;
use ContainerCallbackFixture\Leaf;
use ContainerCallbackFixture\Port;
use ContainerCallbackFixture\Root;
use ContainerCallbackFixture\Target;
use Elide\Compiler\Compiler;
use Elide\Compiler\ContainerCallbackCompiler;
use Elide\Compiler\LiveInstanceCompiler;
use Elide\Configuration;
use Elide\Support\Filesystem;
use Illuminate\Container\Container;

$root = sys_get_temp_dir().'/elide-container-callbacks-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
mkdir($root.'/app');
try {
    Filesystem::write($root.'/app/Types.php', <<<'SOURCE'
<?php
namespace ContainerCallbackFixture;
interface Port {}
interface Extra {}
class Leaf implements Port {}
class SideLeaf extends Leaf implements Extra {}
class Other {}
class Root { public function __construct(public Port $leaf) {} }
#[\Attribute(\Attribute::TARGET_PARAMETER)]
class Value implements \Illuminate\Contracts\Container\ContextualAttribute {
    public function __construct() { $GLOBALS['attributeEvents'][] = 'construct-attribute'; }
    public static function resolve(self $attribute, $container) { $GLOBALS['attributeEvents'][] = 'resolve-attribute'; return 7; }
    public function after(self $attribute, $object, $container) { $GLOBALS['attributeEvents'][] = ['after-attribute', get_debug_type($object)]; }
}
class Constructed { public function __construct(#[Value] public int $value) {} }
class Target { public function handle(#[Value] int $value): int { return $value; } }
SOURCE);
    require $root.'/app/Types.php';
    $classes = [Root::class, Leaf::class, Constructed::class, Target::class];
    $metadata = new Container;
    $metadata->bind(Port::class, Leaf::class);
    $manifest = (new Compiler)->run(new Configuration($root, classes: $classes, passes: ['container', 'methods', 'graphs'], intrinsics: ['framework.stock-helpers']), application: $metadata);
    $compiler = new ContainerCallbackCompiler;
    $makePrefix = (new LiveInstanceCompiler)->prefix($root, true);
    $sdk = $compiler->compile($root, makePrefix: $makePrefix);
    if ($sdk['files'] === []) {
        throw new RuntimeException('Stock SDK callback body did not compile: '.json_encode($compiler->diagnostics));
    }
    if (($manifest['framework_overlays'][Container::class] ?? null) !== $sdk['map'][Container::class]
        || file_get_contents($root.'/.elide/framework/Container.php') !== $sdk['files']['framework/Container.php']) {
        throw new RuntimeException('The container pass did not integrate the SDK callback body.');
    }
    foreach ($sdk['files'] as $path => $source) {
        Filesystem::write($root.'/.elide/'.$path, $source);
        $manifest['artifacts'][$path] = hash('sha256', $source);
    }
    $manifest['framework_overlays'] += $sdk['map'];
    Filesystem::write($root.'/.elide/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    Filesystem::write($root.'/sdk-map.php', '<?php return '.var_export($sdk['map'], true).';');
    $binding = new ReflectionMethod(Container::class, 'getClosure');
    Filesystem::write($root.'/binding-lines.php', '<?php return '.var_export([$binding->getStartLine(), $binding->getEndLine()], true).';');
    Filesystem::write($root.'/run.php', '<?php require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';'.<<<'SOURCE'
require __DIR__.'/app/Types.php';
$mode = $argv[1];
if (class_exists(Illuminate\Container\Container::class, false)) { throw new RuntimeException('Container unexpectedly preloaded before test activation.'); }
if ($mode === 'preloaded') { class_exists(Illuminate\Container\Container::class); }
if ($mode !== 'native') {
    define('Elide\\Generated\\PROJECT_ROOT', __DIR__);
    Elide\Runtime\FrameworkOverlay::install(require __DIR__.'/sdk-map.php', __DIR__.'/.elide');
    require __DIR__.'/.elide/autoload.php';
}
if (str_starts_with($argv[2], 'is_object-')) {
    if ($argv[2] === 'is_object-redefined') {
        eval('function is_object($value) { throw new LogicException("Callback dispatch called user is_object"); }');
    }
    $probe = new Illuminate\Container\Container;
    $probe->resolving(stdClass::class, static function () { echo 'hit'; });
    $probe->make(DateTimeImmutable::class);
    $probe->make(stdClass::class);
    exit;
}
if (str_starts_with($argv[2], 'count-') || $argv[2] === 'is_string-disabled') {
    if ($argv[2] === 'count-redefined') {
        eval('function count($value, $mode = 0) { throw new LogicException("Callback dispatch called user count"); }');
    }
    if ($argv[2] === 'count-namespaced') {
        eval('namespace Illuminate\\Container; function count($value, $mode = 0) { throw new LogicException("Callback dispatch called namespaced count"); }');
    }
    $probe = new Illuminate\Container\Container;
    $r = [Illuminate\Foundation\Http\FormRequest::class => []];
    $a = [
        Illuminate\Contracts\Console\Kernel::class => [],
        Illuminate\Contracts\Http\Kernel::class => [],
        Illuminate\Contracts\Validation\ValidatesWhenResolved::class => [],
        'view' => [static function () { echo 'hit'; }],
    ];
    (new ReflectionProperty($probe, 'resolvingCallbacks'))->setValue($probe, $r);
    (new ReflectionProperty($probe, 'afterResolvingCallbacks'))->setValue($probe, $a);
    $invoke = new ReflectionMethod($probe, 'fireResolvingCallbacks');
    $invoke->invoke($probe, 'unused', new ContainerCallbackFixture\Other);
    class_alias(ContainerCallbackFixture\Other::class, 'View');
    $invoke->invoke($probe, 'unused', new ContainerCallbackFixture\Other);
    exit;
}
if ($argv[2] === 'early') {
    eval('namespace Illuminate\\Container; function array_merge(...$arrays) { $GLOBALS["mergeEffects"][] = array_map("count", $arrays); return \\array_merge(...$arrays); }');
}
$base = $mode === 'native' ? Illuminate\Container\Container::class : Elide\Generated\Container::class;
$GLOBALS['mergeEffects'] = $GLOBALS['events'] = $GLOBALS['attributeEvents'] = [];
$app = new $base;
$app->bind(ContainerCallbackFixture\Port::class, ContainerCallbackFixture\Leaf::class);
$set = static function (string $name, $value) use ($app): void { (new ReflectionProperty(Illuminate\Container\Container::class, $name))->setValue($app, $value); };
$read = static function (string $name) use ($app) { return (new ReflectionProperty(Illuminate\Container\Container::class, $name))->getValue($app); };
$take = static function () use ($app): array {
    try {
        $object = $app->make(ContainerCallbackFixture\Root::class);
        return ['ok', $object->leaf::class];
    } catch (Throwable $error) {
        return [$error::class, preg_replace('/, called in .*/s', '', $error->getMessage()), count((new ReflectionProperty(Illuminate\Container\Container::class, 'with'))->getValue($app))];
    }
};
$event = static function (string $name): Closure {
    return static function ($object) use ($name): void {
        $GLOBALS['events'][] = [$name, is_object($object) ? $object::class : get_debug_type($object),
            array_values(array_filter(array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 'function'), static fn ($function) => in_array($function, ['fireResolvingCallbacks', 'fireAfterResolvingCallbacks'], true)))];
    };
};
$rows = [];
$app->resolving(ContainerCallbackFixture\Other::class, $event('unused'));
$app->afterResolving(ContainerCallbackFixture\Other::class, $event('unused-after'));
$rows['irrelevant'] = [$take(), $GLOBALS['events'], $GLOBALS['mergeEffects']];
// A matching empty map must still execute native array_merge, including its first binding.
$set('resolvingCallbacks', [ContainerCallbackFixture\Root::class => []]);
$take();
if ($argv[2] === 'late') {
    eval('namespace Illuminate\\Container; function array_merge(...$arrays) { $GLOBALS["mergeEffects"][] = array_map("count", $arrays); return \\array_merge(...$arrays); }');
}
$GLOBALS['mergeEffects'] = [];
$set('resolvingCallbacks', [ContainerCallbackFixture\Root::class => []]);
$rows['matching-empty'] = [$take(), $GLOBALS['mergeEffects']];
if (($argv[2] === 'early') !== ($GLOBALS['mergeEffects'] !== [])) { throw new RuntimeException('Native first-call helper binding changed.'); }
$set('resolvingCallbacks', []);
$set('afterResolvingCallbacks', []);
$app->resolving(ContainerCallbackFixture\Leaf::class, static function ($object, $container) use ($event): void {
    $GLOBALS['events'][] = ['first'];
    $container->resolving(ContainerCallbackFixture\Leaf::class, $event('next-pass'));
    $container->afterResolving(ContainerCallbackFixture\Leaf::class, $event('same-pass'));
});
$GLOBALS['events'] = $GLOBALS['mergeEffects'] = [];
$rows['mutations'] = [$take(), $take(), $GLOBALS['events'], $GLOBALS['mergeEffects']];
$set('resolvingCallbacks', []);
$set('afterResolvingCallbacks', []);
$app->extend(ContainerCallbackFixture\Leaf::class, static fn () => new ContainerCallbackFixture\SideLeaf);
$app->afterResolving(ContainerCallbackFixture\Extra::class, $event('post-extender'));
$GLOBALS['events'] = $GLOBALS['mergeEffects'] = [];
$rows['extender'] = [$take(), $GLOBALS['events'], $GLOBALS['mergeEffects']];
$set('resolvingCallbacks', []);
$set('afterResolvingCallbacks', []);
$autoloads = [];
$loader = static function ($class) use (&$autoloads): void { if ($class === 'CallbackFutureAlias') { $autoloads[] = $class; } };
spl_autoload_register($loader, true, true);
$app->resolving('CallbackFutureAlias', $event('alias'));
$GLOBALS['events'] = $GLOBALS['mergeEffects'] = [];
$first = $take();
class_alias(ContainerCallbackFixture\Leaf::class, 'CallbackFutureAlias');
$rows['alias'] = [$first, $take(), $GLOBALS['events'], $GLOBALS['mergeEffects'], $autoloads];
spl_autoload_unregister($loader);
if ($autoloads !== []) { throw new RuntimeException('Prefix autoloaded an unknown callback type.'); }
$set('resolvingCallbacks', []);
$set('afterResolvingCallbacks', []);
$GLOBALS['attributeEvents'] = [];
$rows['attributes'] = [$app->make(ContainerCallbackFixture\Constructed::class)->value, $app->call([new ContainerCallbackFixture\Target, 'handle']), $GLOBALS['attributeEvents']];
$variantTake = static function ($container): array {
    $container->bind(ContainerCallbackFixture\Port::class, ContainerCallbackFixture\Leaf::class);
    try { return ['ok', $container->make(ContainerCallbackFixture\Root::class)->leaf::class]; }
    catch (Throwable $error) { return [$error::class, preg_replace('/, called in .*/s', '', $error->getMessage()), count((new ReflectionProperty(Illuminate\Container\Container::class, 'with'))->getValue($container)), count((new ReflectionProperty(Illuminate\Container\Container::class, 'buildStack'))->getValue($container))]; }
};
eval('class CallbackOverrideContainer extends \\'.$base.' { protected function fireCallbackArray($object, array $callbacks) { $GLOBALS["overrideEffects"]++; parent::fireCallbackArray($object, $callbacks); } }');
$GLOBALS['overrideEffects'] = 0;
$rows['override'] = [$variantTake(new CallbackOverrideContainer), $GLOBALS['overrideEffects']];
if ($GLOBALS['overrideEffects'] === 0) { throw new RuntimeException('Callback override effects were skipped.'); }
$malformed = new $base;
(new ReflectionProperty(Illuminate\Container\Container::class, 'resolvingCallbacks'))->setValue($malformed, [0 => []]);
$rows['malformed-key'] = $variantTake($malformed);
$malformed = new $base;
(new ReflectionProperty(Illuminate\Container\Container::class, 'resolvingCallbacks'))->setValue($malformed, new ArrayObject);
$rows['malformed-storage'] = $variantTake($malformed);
if (PHP_VERSION_ID >= 80400) {
    eval('class CallbackHookContainer extends \\'.$base.' { protected $resolvingCallbacks = [] { get { $GLOBALS["hookEffects"]++; return $this->resolvingCallbacks; } set { $this->resolvingCallbacks = $value; } } }');
    $hooked = new CallbackHookContainer;
    (new ReflectionProperty($hooked, 'resolvingCallbacks'))->setValue($hooked, [ContainerCallbackFixture\Other::class => [static function () {}]]);
    $GLOBALS['hookEffects'] = 0;
    $rows['hooks'] = [$variantTake($hooked), $GLOBALS['hookEffects']];
    if ($GLOBALS['hookEffects'] === 0) { throw new RuntimeException('Callback property hooks were skipped.'); }
}
if ($mode !== 'native') {
    $build = (new ReflectionProperty($app, '__elideBuildCallbacks'))->getValue();
    $call = (new ReflectionProperty($app, '__elideCallCallbacks'))->getValue();
    // Both injected helpers are defined before the first method call. The stock
    // control must activate the method plan, and both overrides must go native.
    $expectedMethod = $argv[2] === 'stock';
    if (($build[$app::class] ?? null) !== true || ($call[$app::class] ?? null) !== $expectedMethod) { throw new RuntimeException('Unexpected constructor or method policy.'); }
    $policy = (new ReflectionMethod(Illuminate\Container\Container::class, 'fireResolvingCallbacks'))->getStaticVariables()['__elideCallbackPolicies'] ?? [];
    $accepted = (new ReflectionProperty($app, '__elideCallDefinitions'))->getValue();
    if (isset($accepted[ContainerCallbackFixture\Target::class]) !== $expectedMethod || ($expectedMethod && !$accepted[ContainerCallbackFixture\Target::class])) { throw new RuntimeException('Unexpected compiled method case eligibility.'); }
    if (($mode === 'cold') !== (($policy[$app::class] ?? false) === true)) { throw new RuntimeException('SDK callback policy activation or preloaded fallback changed.'); }
    $closure = $app->getBindings()[ContainerCallbackFixture\Port::class]['concrete'];
    if (!Elide\Runtime\BindingRecipe::matches($closure, ContainerCallbackFixture\Port::class, ContainerCallbackFixture\Leaf::class, Elide\Generated\GraphDefinition::POLICY['binding'])) { throw new RuntimeException('SDK overlay disabled bound graph recipes.'); }
    $binding = new ReflectionMethod(Illuminate\Container\Container::class, 'getClosure');
    if ([$binding->getStartLine(), $binding->getEndLine()] !== require __DIR__.'/binding-lines.php') { throw new RuntimeException('SDK native closure source ranges changed.'); }
    $method = new ReflectionMethod(Illuminate\Container\Container::class, 'fireResolvingCallbacks');
    $expectedFile = $mode === 'cold' ? __DIR__.'/.elide/framework/Container.php' : (require __DIR__.'/sdk-map.php')[Illuminate\Container\Container::class]['original']['external'];
    if ($method->getFileName() !== $expectedFile) { throw new RuntimeException('SDK ownership or preloaded mapping changed.'); }
    $original = Elide\Generated\BuildCallbackPolicy::POLICY['file'];
    Elide\Runtime\DefinitionPlan::framework($original, '/synthetic/undeclared-sdk-file.php');
    if (Elide\Runtime\AttributeCallbacks::stock($app, Elide\Generated\BuildCallbackPolicy::POLICY)) { throw new RuntimeException('An unloaded framework file was accepted as method identity.'); }
    Elide\Runtime\DefinitionPlan::framework($original, $expectedFile);
}
// Laravel registers these maps via FormRequestServiceProvider, ContextServiceProvider,
// ApplicationBuilder and ServiceProvider::loadViewsFrom. Test the live sets in both
// orders, without optional providers, and across alias creation in the same process.
$probe = new $base;
$invoke = new ReflectionMethod($probe, 'fireResolvingCallbacks');
$callbacks = static function (array $keys) use ($event): array {
    $result = [];
    foreach ($keys as $key) { $result[$key] = [$event((string) $key)]; }
    return $result;
};
$resolve = $callbacks([Illuminate\Log\Context\Repository::class, Illuminate\Foundation\Http\FormRequest::class]);
$after = $callbacks([Illuminate\Contracts\Console\Kernel::class, Illuminate\Contracts\Http\Kernel::class, 'view', Illuminate\Contracts\Validation\ValidatesWhenResolved::class]);
$observer = new class implements Illuminate\Contracts\Validation\ValidatesWhenResolved { public function validateResolved() {} };
$unknown = [];
$loader = static function ($name) use (&$unknown) { $unknown[] = $name; };
$probe->bind(ContainerCallbackFixture\Port::class, ContainerCallbackFixture\Leaf::class);
foreach (['before', 'after'] as $phase) {
    if ($phase === 'after') { class_alias(ContainerCallbackFixture\Leaf::class, 'view'); }
    (new ReflectionProperty($probe, 'resolvingCallbacks'))->setValue($probe, $resolve);
    (new ReflectionProperty($probe, 'afterResolvingCallbacks'))->setValue($probe, $after);
    $GLOBALS['events'] = [];
    $probe->make(ContainerCallbackFixture\Root::class);
    $rows['provider-graph'][] = $GLOBALS['events'];
    spl_autoload_register($loader, true, true);
    foreach ([
        [$resolve, $after],
        [array_reverse($resolve), array_reverse($after)],
        [array_slice($resolve, 1), $after],
        [$resolve, array_diff_key($after, ['view' => true])],
        [array_slice($resolve, 1), array_diff_key($after, ['view' => true])],
        [$resolve, [ContainerCallbackFixture\Other::class => [$event('different')]] + array_slice($after, 1)],
        [$resolve + $callbacks([ContainerCallbackFixture\Other::class]), $after],
        [$resolve, ['view' => null] + $after],
        [$resolve, ['view' => 42] + $after],
        [$resolve, [0 => []] + array_slice($after, 1)],
    ] as [$r, $a]) {
        (new ReflectionProperty($probe, 'resolvingCallbacks'))->setValue($probe, $r);
        (new ReflectionProperty($probe, 'afterResolvingCallbacks'))->setValue($probe, $a);
        foreach (['unrelated', 'view', Illuminate\Foundation\Http\FormRequest::class, 0] as $name) {
            foreach ([new ContainerCallbackFixture\Other, new ContainerCallbackFixture\Leaf, $observer, false] as $object) {
                $GLOBALS['events'] = [];
                try { $invoke->invoke($probe, $name, $object); }
                catch (Throwable $error) { $GLOBALS['events'][] = $error::class; }
                $rows['provider-callbacks'][] = $GLOBALS['events'];
            }
        }
    }
    spl_autoload_unregister($loader);
}
if ($unknown !== []) { throw new RuntimeException('Callback matching autoloaded a class: '.json_encode($unknown)); }
echo json_encode($rows, JSON_THROW_ON_ERROR);
SOURCE);
    foreach (['stock', 'early', 'late', 'count-disabled', 'count-redefined', 'count-namespaced', 'is_object-disabled', 'is_object-redefined', 'is_string-disabled'] as $helper) {
        $probeBuiltin = str_contains($helper, '-');
        $options = $probeBuiltin && $helper !== 'count-namespaced' ? ['-d', 'disable_functions='.explode('-', $helper)[0]] : [];
        $rows = [];
        foreach (['native', 'cold', 'preloaded'] as $mode) {
            $pipes = [];
            $process = proc_open([PHP_BINARY, ...$options, $root.'/run.php', $mode, $helper], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0 || $error !== '') {
                throw new RuntimeException('SDK callback child failed: '.$output.$error);
            }
            if ($probeBuiltin && $output !== 'hit') {
                throw new RuntimeException('Unexpected callback result for '.$helper.' in '.$mode);
            }
            $rows[$mode] = $probeBuiltin ? $output : json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        }
        if ($rows['native'] !== $rows['cold'] || $rows['native'] !== $rows['preloaded']) {
            throw new RuntimeException('SDK callback overlay changed native behavior: '.json_encode($rows));
        }
    }
    echo "PASS: cold/preloaded SDK callbacks, native snapshots/frames/helper binding, alias/extender state, active constructor/method/attribute/binding plans.\n";
} finally {
    Filesystem::remove($root);
}
