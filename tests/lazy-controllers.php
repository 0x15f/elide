<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

if (ini_get('opcache.enable_cli')) {
    $status = opcache_get_status(false);
    if (! ($status['opcache_enabled'] ?? false) || (ini_get('opcache.jit') === 'tracing' && ! ($status['jit']['on'] ?? false))) {
        throw new RuntimeException('Requested opcode cache/JIT was not active.');
    }
}

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Project;
use Elide\Source\Definition;
use Elide\Support\Filesystem;
use Illuminate\Routing\ControllerDispatcher;

$stockHelpers = in_array('--stock-helpers', $argv, true);
$root = sys_get_temp_dir().'/elide-lazy-controllers-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$child = static function (string $mode, string $case) use ($root): array {
    $command = [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0'];
    foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $setting) {
        $command = [...$command, '-d', $setting.'='.ini_get($setting)];
    }
    $process = proc_open([...$command, $root.'/run.php', $mode, $case], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start lazy-controller child.');
    }
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $error !== '') {
        throw new RuntimeException('Lazy-controller child failed: '.$mode.' '.$case.' '.$output.$error);
    }

    return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
};

try {
    try {
        new Configuration($root, passes: [], intrinsics: ['controllers.lazy']);
        throw new LogicException('Lazy declarations without controllers were accepted.');
    } catch (InvalidArgumentException $error) {
        $check(str_contains($error->getMessage(), 'requires the controllers pass'), 'Lazy declarations require controllers.');
    }
    mkdir($root.'/collision/app', 0700, true);
    foreach (['ControllerDefinitions', 'ControllerDispatcher'] as $symbol) {
        foreach (['class', 'interface', 'trait', 'enum'] as $kind) {
            Filesystem::write($root.'/collision/app/Conflict.php', '<?php namespace eLiDe\\gEnErAtEd; '.$kind.' '.strtolower($symbol).' { '.($kind === 'enum' ? 'case Value;' : '').' }');
            try {
                (new Compiler)->run(new Configuration($root.'/collision', passes: ['controllers'], intrinsics: ['controllers.lazy']));
                throw new LogicException('Cold mapped generated identity was accepted.');
            } catch (RuntimeException $error) {
                $check(str_contains($error->getMessage(), 'conflict with application source'), 'Reserved class-like identities reject before publication.');
            }
        }
    }
    Filesystem::write($root.'/app/Workload.php', <<<'SOURCE'
<?php
namespace LazyControllerFixture;
class Dependency { public function __construct(public string $value = 'initial') {} }
class ParentController { public function inherited(Dependency $dependency, string $value = 'inherited'): array { return [$dependency->value, $value]; } }
class Controller extends ParentController { public function show(Dependency $dependency, string $value = 'default'): array { return [$dependency->value, $value]; } }
class Pipe { public function handle($passable, $next) { return $next($passable); } }
SOURCE);
    Filesystem::write($root.'/vendor/autoload.php', '<?php require_once '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).'; spl_autoload_register(static function ($class) { if (str_starts_with($class, \'LazyControllerFixture\\\\\')) { require_once __DIR__.\'/../app/Workload.php\'; } });');
    foreach (['eager', 'lazy', 'lazy-immutable'] as $mode) {
        $config = new Configuration($root, output: '.elide-'.$mode, passes: ['controllers', 'pipelines'],
            intrinsics: [...($stockHelpers ? ['framework.stock-helpers'] : []), ...($mode !== 'eager' ? ['controllers.lazy'] : []), ...($mode === 'lazy-immutable' ? ['release.immutable'] : [])]);
        Project::load($config, false);
        $manifest = (new Compiler)->run($config);
        $check($manifest['format'] === Compiler::FORMAT, 'Current artifact format is emitted.');
        $check((bool) array_filter($manifest['diagnostics'], static fn ($entry) => $entry->symbol === 'controllers.lazy') === ($mode !== 'eager'), 'Only explicit lazy builds report the contract.');
    }
    $eager = file_get_contents($root.'/.elide-eager/autoload.php');
    $lazy = file_get_contents($root.'/.elide-lazy/autoload.php');
    $guard = 'if (! \\Elide\\Runtime\\DefinitionPlan::accepts(\\Illuminate\\Routing\\ControllerDispatcher::class, '
        .var_export(Definition::of(new ReflectionClass(ControllerDispatcher::class), $root), true).')) {';
    $eagerBlock = $guard."\n    throw new \\RuntimeException('Generated controller dispatcher requires its compiled framework definition.');\n}\nrequire_once __DIR__.'/ControllerDispatcher.php';\n";
    $check(str_contains($eager, $eagerBlock), 'Default eager guard and require source bytes remain unchanged.');
    $check(strpos($eager, $eagerBlock) < strpos($eager, 'spl_autoload_register('), 'Default controller loading remains before loader registration.');
    $check(! str_contains($eager, '$__elideControllerOwned') && ! str_contains($eager, '$__elideControllerLoading'), 'Default source contains no lazy ownership or loading machinery.');
    $check(! str_contains($lazy, $eagerBlock), 'Opt-in defers the complete eager guard block.');
    $eagerDispatcher = file_get_contents($root.'/.elide-eager/ControllerDispatcher.php');
    $lazyDispatcher = file_get_contents($root.'/.elide-lazy/ControllerDispatcher.php');
    $check($eagerDispatcher === $lazyDispatcher, 'All dispatcher definitions, cases and runtime guards remain byte-identical.');
    $check($eagerDispatcher === file_get_contents($root.'/.elide-lazy-immutable/ControllerDispatcher.php'), 'Immutable composition retains every dispatcher byte.');
    preg_match_all('/^[ \t]*case ([^\n]+):[ \t]*$/m', $eagerDispatcher, $cases);
    $check(count($cases[1]) >= 4, 'The full fixture includes inherited and unrelated class cases.');

    Filesystem::write($root.'/run.php', <<<'SOURCE'
<?php
require __DIR__.'/vendor/autoload.php';
$mode = $argv[1]; $case = $argv[2];
$symbols = ['Elide\Generated\ControllerDefinitions', 'Elide\Generated\ControllerDispatcher'];
$native = 'Illuminate\Routing\ControllerDispatcher';
$directory = __DIR__.'/.elide-'.$mode;
$state = static fn () => [class_exists($symbols[0], false), class_exists($symbols[1], false)];
$expect = static function (bool $ok, string $message): void { if (! $ok) { throw new RuntimeException($message); } };
$reject = static function (callable $operation, string $reason) use ($expect): void {
    try { $operation(); throw new LogicException('Expected controller rejection was absent.'); }
    catch (RuntimeException $error) { $expect(str_contains($error->getMessage(), $reason), 'Wrong rejection: '.$error->getMessage()); }
};
if ($case === 'preload-owned' || $case === 'preload-bad-parent') {
    if ($case === 'preload-bad-parent') { eval('namespace Illuminate\Routing; class ControllerDispatcher {}'); }
    require $directory.'/ControllerDispatcher.php';
    if ($case === 'preload-bad-parent') {
        $reject(static fn () => require $directory.'/autoload.php', 'requires its compiled framework definition');
    } else {
        require $directory.'/autoload.php';
        $expect($state() === [true, true], 'Legitimate owned preloading was rejected.');
    }
    echo json_encode(['passed' => true], JSON_THROW_ON_ERROR); exit;
}
if (str_starts_with($case, 'occupied-')) {
    if ($case === 'occupied-class') { eval('namespace Elide\Generated; class ControllerDispatcher {}'); }
    elseif ($case === 'occupied-interface') { eval('namespace Elide\Generated; interface ControllerDefinitions {}'); }
    elseif ($case === 'occupied-trait') { eval('namespace Elide\Generated; trait ControllerDispatcher {}'); }
    elseif ($case === 'occupied-enum') { eval('namespace Elide\Generated; enum ControllerDispatcher { case Test; }'); }
    elseif ($case === 'occupied-alias') { class OtherDefinition {} class_alias(OtherDefinition::class, strtolower($symbols[0])); }
    elseif ($case === 'occupied-artifact') { require __DIR__.'/.elide-eager/ControllerDispatcher.php'; }
    else { throw new RuntimeException('Unknown ownership fixture.'); }
    $reject(static fn () => require $directory.'/autoload.php', 'Generated controller declaration ownership mismatch');
    echo json_encode(['rejected' => true], JSON_THROW_ON_ERROR); exit;
}
if ($case === 'corrupt') {
    $file = $directory.'/ControllerDispatcher.php'; $original = file_get_contents($file);
    file_put_contents($file, $original."\n// corruption\n");
    try { $reject(static fn () => require $directory.'/autoload.php', 'Generated artifact changed: ControllerDispatcher.php'); }
    finally { file_put_contents($file, $original); }
    echo json_encode(['rejected' => true], JSON_THROW_ON_ERROR); exit;
}
if ($mode !== 'native') {
    require $directory.'/autoload.php';
    $expect($state() === [$mode === 'eager', $mode === 'eager'], 'Initial declaration visibility violates the selected contract.');
}
if ($case === 'dispatch') {
    $container = new Illuminate\Container\Container;
    // The real Application binds this constructor type to itself. Match that setup in all three controls.
    $container->instance(Illuminate\Container\Container::class, $container);
    $class = $mode === 'native' ? $native : $symbols[1];
    $container->bind(Illuminate\Routing\Contracts\ControllerDispatcher::class, $class);
    $dispatcher = $container->make(Illuminate\Routing\Contracts\ControllerDispatcher::class);
    $expect((new ReflectionProperty($native, 'container'))->getValue($dispatcher) === $container, 'Dispatcher received a different container.');
    $trace = [];
    $container->resolving(LazyControllerFixture\Dependency::class, static function ($value, $actual) use (&$trace, $container): void {
        $trace[] = ['resolved', $value->value, $actual === $container];
    });
    $container->bind(LazyControllerFixture\Dependency::class, static function () use (&$trace) { $trace[] = ['factory', 'one']; return new LazyControllerFixture\Dependency('one'); });
    $route = new Illuminate\Routing\Route(['GET'], '/', []); $route->bind(Illuminate\Http\Request::create('/'));
    $controller = new LazyControllerFixture\Controller;
    $first = $dispatcher->dispatch($route, $controller, 'show');
    $container->bind(LazyControllerFixture\Dependency::class, static function () use (&$trace) { $trace[] = ['factory', 'two']; return new LazyControllerFixture\Dependency('two'); });
    $second = $dispatcher->dispatch($route, $controller, 'show');
    $inherited = $dispatcher->dispatch($route, $controller, 'inherited');
    class UncompiledController { public function show(LazyControllerFixture\Dependency $dependency, string $value = 'fallback'): array { return [$dependency->value, $value]; } }
    $fallback = $dispatcher->dispatch($route, new UncompiledController, 'show');
    $expect([$first, $second, $inherited, $fallback] === [['one', 'default'], ['two', 'default'], ['two', 'inherited'], ['two', 'fallback']], 'Live bindings/defaults/inheritance/fallback changed.');
    echo json_encode(['values' => [$first, $second, $inherited, $fallback], 'trace' => $trace], JSON_THROW_ON_ERROR); exit;
}
if ($case === 'unknown') {
    $before = $state();
    foreach ($symbols as $symbol) { $expect(! class_exists($symbol.'Extra', true), 'Unknown generated symbol was declared.'); }
    $expect($state() === $before, 'An unrelated autoload loaded controller declarations.');
} elseif ($case === 'definitions' || $case === 'dispatcher') {
    $name = '\\'.strtolower($symbols[$case === 'definitions' ? 0 : 1]);
    $expect(class_exists($name), 'Ordinary case-insensitive class_exists did not autoload.');
    foreach ($symbols as $symbol) {
        $reflection = new ReflectionClass($symbol);
        $expect($reflection->getName() === $symbol && $reflection->getFileName() === realpath($directory.'/ControllerDispatcher.php'), 'Generated symbol has foreign ownership.');
    }
    $expect($state() === [true, true], 'The two symbols did not load together.');
} elseif ($case === 'direct') {
    $name = '\\'.strtolower($symbols[1]); $dispatcher = new $name(new Illuminate\Container\Container);
    $expect($dispatcher::class === $symbols[1], 'Direct case-insensitive construction failed.');
} elseif ($case === 'repeat') {
    require $directory.'/autoload.php';
    $expect($state() === [$mode === 'eager', $mode === 'eager'], 'Repeated cold activation changed visibility.');
    $expect(class_exists($symbols[0]), 'Repeated activation broke first use.');
    require $directory.'/autoload.php';
    $expect($state() === [true, true], 'Repeated owned activation failed.');
} elseif ($case === 'parent') {
    $expect(! class_exists($native, false), 'Deferred-parent control was already loaded.');
    eval('namespace Illuminate\Routing; class ControllerDispatcher {}');
    $reject(static fn () => class_exists($symbols[1]), 'requires its compiled framework definition');
    $expect($state() === [false, false], 'Rejected parent declared a generated class.');
} elseif ($case === 'inject' || $case === 'reenter') {
    $expect(! class_exists($native, false), 'Parent-autoload control was already loaded.');
    $hook = static function (string $class) use ($native, $symbols, $case): void {
        if (strcasecmp($class, $native) !== 0) { return; }
        if ($case === 'inject') { eval('namespace Elide\Generated; class ControllerDefinitions {}'); }
        else { class_exists($symbols[0]); }
    };
    spl_autoload_register($hook, true, true);
    try { $reject(static fn () => class_exists($symbols[1]), $case === 'inject' ? 'ownership mismatch' : 'Reentrant generated controller declaration loading'); }
    finally { spl_autoload_unregister($hook); }
    if ($case === 'reenter') {
        $expect($state() === [false, false], 'Reentrant loading declared a generated class.');
        $expect(class_exists($symbols[1]), 'Loading latch was not reset after the failure.');
    } else {
        $expect(! class_exists($symbols[1], false), 'Injected declaration was accepted.');
    }
} else { throw new RuntimeException('Unknown lazy-controller case.'); }
echo json_encode(['passed' => true], JSON_THROW_ON_ERROR);
SOURCE);

    foreach (['eager', 'lazy'] as $mode) {
        foreach (['unknown', 'definitions', 'dispatcher', 'direct', 'repeat', 'corrupt'] as $case) {
            $check($child($mode, $case) !== [], $mode.' '.$case);
        }
    }
    $native = $child('native', 'dispatch');
    foreach (['eager', 'lazy'] as $mode) {
        $check($child($mode, 'dispatch') === $native, 'Matched native/generated binding, callback and fallback trace: '.$mode);
    }
    foreach (['occupied-class', 'occupied-interface', 'occupied-trait', 'occupied-enum', 'occupied-alias', 'occupied-artifact', 'parent', 'inject', 'reenter'] as $case) {
        $check($child('lazy', $case) !== [], 'Lazy fail-closed/owned namespace control: '.$case);
    }
    foreach (['preload-owned', 'preload-bad-parent'] as $case) {
        $check($child('lazy-immutable', $case) !== [], 'Preloaded owned definitions retain the parent guard: '.$case);
    }
    echo 'PASS: '.$checks.' lazy controller declaration, complete-case, ownership, source guard and live binding checks'.($stockHelpers ? ' (stock helpers)' : '').".\n";
} finally {
    Filesystem::remove($root);
}
