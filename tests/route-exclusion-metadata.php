<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Compiler\NativeMethod;
use Elide\Configuration;
use Elide\Project;
use Elide\Runtime\Artifact;
use Elide\Source\Syntax;
use Elide\Support\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

$stock = in_array('--stock-helpers', $argv, true);
$keep = in_array('--keep-fixture', $argv, true);
$counted = in_array('--expect-counts', $argv, true);
$root = sys_get_temp_dir().'/elide-route-exclusion-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
$feature = method_exists(Route::class, 'attributeProvidedControllerMiddlewareExclusions');
$checks = [];
$invoke = static function (string $mode, string $variant = 'ordinary') use ($root): array {
    $command = [PHP_BINARY];
    foreach (['opcache.enable_cli', 'opcache.jit', 'opcache.jit_buffer_size'] as $option) {
        $command = [...$command, '-d', $option.'='.ini_get($option)];
    }
    $process = proc_open([...$command, '-d', 'opcache.file_update_protection=0', '-d', 'zend.exception_ignore_args=0', $root.'/run.php', $mode, $variant], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    Filesystem::write($root.'/'.$variant.'-'.$mode.'.stdout.json', $stdout);
    Filesystem::write($root.'/'.$variant.'-'.$mode.'.stderr.log', $stderr);
    if ($code !== 0 || $stderr !== '') {
        throw new RuntimeException('Route exclusion child failed: '.$mode.' '.$variant.' '.$stderr.$stdout);
    }

    return json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
};
try {
    Filesystem::write($root.'/app/Fixtures.php', '<?php
namespace ElideTerminationFixture;
class Plain { public function run() {} public function alternate() {} }
class ParentPlain { public function run() {} }
class ChildPlain extends ParentPlain {}
trait PlainTrait { public function traitRun() {} }
class TraitPlain { use PlainTrait; }
#[\\Attribute(\\Attribute::TARGET_CLASS | \\Attribute::TARGET_METHOD)]
class Noise { public function __construct() { $GLOBALS[\'events\'][] = \'noise-constructor\'; } }
#[Noise]
class Noisy { public function run() {} }
class NoisyMethod { #[Noise] public function run() {} }
#[\\Illuminate\\Routing\\Attributes\\Controllers\\WithoutMiddleware(\'one\')]
class Excluded { public function run() {} }
class MethodExcluded { #[\\Illuminate\\Routing\\Attributes\\Controllers\\WithoutMiddleware(\'two\')] public function run() {} }
#[\\Illuminate\\Routing\\Attributes\\Controllers\\WithoutMiddleware(\'parent\')]
class ParentExcluded { public function run() {} }
class ChildExcluded extends ParentExcluded {}
#[\\Illuminate\\Routing\\Attributes\\Controllers\\WithoutMiddleware([])]
class Malformed { public function run() {} }
');
    if ($feature) {
        Filesystem::write($root.'/app/Dynamic.php', '<?php
namespace ElideTerminationFixture;
#[\\Attribute(\\Attribute::TARGET_CLASS | \\Attribute::TARGET_METHOD)]
class DynamicExcluded extends \\Illuminate\\Routing\\Attributes\\Controllers\\WithoutMiddleware {
    public function __construct() { $GLOBALS[\'events\'][] = \'dynamic-attribute-constructor\'; parent::__construct($GLOBALS[\'dynamic\'] ?? \'unset\'); }
}
#[DynamicExcluded]
class DynamicController { public function run() {} }
');
    }
    Filesystem::write($root.'/vendor/autoload.php', '<?php require_once '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).'; spl_autoload_register(static function(string $class):void { if(str_starts_with($class, \'ElideTerminationFixture\\\\\')) { require_once __DIR__.\'/../app/\'.(in_array($class,[\'ElideTerminationFixture\\\\DynamicExcluded\',\'ElideTerminationFixture\\\\DynamicController\'],true) ? \'Dynamic.php\' : \'Fixtures.php\'); } });');
    $config = new Configuration($root, passes: ['routes'], intrinsics: $stock ? ['framework.stock-helpers'] : []);
    Project::load($config, false);
    $manifest = (new Compiler)->run($config);
    $new = array_values(array_filter($manifest['diagnostics'], static fn ($entry) => $entry->symbol === 'controller-exclusion-attributes'));
    $enabled = $stock && $feature;
    if (isset($manifest['framework_overlays'][Route::class]) !== $enabled
        || ($enabled && (count($new) !== 1 || $new[0]->status !== 'compiled'))
        || ($stock && ! $feature && (count($new) !== 1 || $new[0]->status !== 'fallback'))) {
        throw new RuntimeException('Route exclusion feature/fallback diagnostics did not match installed protocol.');
    }
    if ($enabled && preg_match_all('/\bclass Route\b/', file_get_contents($root.'/.elide/framework/Route.php')) !== 1) {
        throw new RuntimeException('Route exclusion overlay declaration collided.');
    }
    if ($enabled && ($manifest['framework_overlays'][Route::class]['allow_loaded'] ?? false) !== true) {
        throw new RuntimeException('Preloaded Route native fallback is not declared.');
    }
    $checks['published_artifact'] = Artifact::verify($root.'/.elide')['artifacts'];
    Filesystem::write($root.'/Probes.php', '<?php
namespace ElideTerminationFixture;
class Probe extends \\Illuminate\\Routing\\Route {
    public function __construct() {}
    public function probe(string $class, string $method): array { return $this->attributeProvidedControllerMiddlewareExclusions($class, $method); }
}
class OverrideProbe extends Probe {
    protected function attributeProvidedControllerMiddlewareExclusions(string $class, string $method): array {
        $GLOBALS[\'events\'][] = [\'override\', $class, $method, array_map(static fn($f) => ($f[\'class\'] ?? \'\').\'::\'.$f[\'function\'], debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))];
        return parent::attributeProvidedControllerMiddlewareExclusions($class, $method);
    }
}
');
    Filesystem::write($root.'/Collection.substitute.php', file_get_contents((new ReflectionClass(Collection::class))->getFileName()));
    Filesystem::write($root.'/action.php', <<<'PHP'
<?php
use Illuminate\Routing\Route;
use ElideTerminationFixture\Plain;
use ElideTerminationFixture\Excluded;
use ElideTerminationFixture\MethodExcluded;
$calls = 0;
$shadow = static function () {
    eval('namespace Illuminate\\Support; function explode(...$args) { ++$GLOBALS["calls"]; return \\explode(...$args); }');
};
if ($variant === 'action-helper') { $shadow(); }
if ($variant === 'action-substitute') {
    eval('namespace Illuminate\\Routing; class RouteAction { public static function containsSerializedClosure(array $action) { ++$GLOBALS["calls"]; return false; } }');
}
class CustomRoute extends Route {
    public function getControllerClass() { ++$GLOBALS['calls']; return parent::getControllerClass(); }
}
$route = (new ReflectionClass(Route::class))->newInstanceWithoutConstructor();
$cases = [];
$check = static function ($controller, $uses, $excluded = []) use (&$cases) {
    $controller->action = ['uses' => $uses, 'excluded_middleware' => $excluded];
    $cases[] = $controller->excludedMiddleware();
};
$check($route, Plain::class.'@run');
$check($route, Plain::class.'@run', ['live']);
if ($variant === 'action-late') { $shadow(); }
$check($route, Plain::class.'@alternate');
$check($route, Excluded::class.'@run');
$check($route, MethodExcluded::class.'@run', ['extra']);
$check($route, '\\'.Plain::class.'@run');
$check($route, static function () {});
$check((new ReflectionClass(CustomRoute::class))->newInstanceWithoutConstructor(), Plain::class.'@run');
$vars = (new ReflectionMethod(Route::class, 'excludedControllerMiddleware'))->getStaticVariables();
echo json_encode(['cases'=>[$cases, $calls], 'ready'=>$vars['__elidePlainActions'] ?? false], JSON_THROW_ON_ERROR);
PHP);
    Filesystem::write($root.'/run.php', '<?php
require __DIR__.\'/vendor/autoload.php\';
$mode = $argv[1] ?? \'native\';
$variant = $argv[2] ?? \'ordinary\';
if ($variant === \'substitute\') spl_autoload_register(static function($class) { if ($class === \'Illuminate\\\\Support\\\\Collection\') require __DIR__.\'/Collection.substitute.php\'; },true,true);
if ($variant === \'preloaded-route\') class_exists(Illuminate\\Routing\\Route::class);
require __DIR__.\'/app/Fixtures.php\';
if ($mode === \'compiled\') require __DIR__.\'/.elide/autoload.php\';
require __DIR__.\'/Probes.php\';
if (str_starts_with($variant, \'action-\')) { require __DIR__.\'/action.php\'; exit; }
$feature = method_exists(Illuminate\\Routing\\Route::class, \'attributeProvidedControllerMiddlewareExclusions\');
if ($variant === \'active-helper\') eval(\'namespace Illuminate\\\\Support; function array_filter($items, $callback=null, $mode=0) { $GLOBALS["events"][]="active-array-filter"; return ["observable-helper-result"]; }\');
$GLOBALS[\'events\'] = [];
$GLOBALS[\'loads\'] = [];
spl_autoload_register(static function($class) { $GLOBALS[\'loads\'][] = $class; }, true, true);
set_error_handler(static function($severity,$message) { $GLOBALS[\'events\'][] = [\'warning\',$severity,$message]; return true; });
$probe = new ElideTerminationFixture\\Probe;
$out = [];
$run = static function($label,$class,$method,$route=null) use (&$out,$probe) {
    $GLOBALS[\'events\'] = []; $GLOBALS[\'loads\'] = [];
    try { $result = ($route ?? $probe)->probe($class,$method); $exception=null; }
    catch(Throwable $e) { $result=null; $exception=[$e::class,$e->getMessage(),array_map(static fn($f)=>($f[\'class\']??\'\').\'::\'.$f[\'function\'],$e->getTrace())]; }
    $out[$label] = [\'result\'=>$result,\'exception\'=>$exception,\'events\'=>$GLOBALS[\'events\'],\'autoload\'=>$GLOBALS[\'loads\']];
};
$base = \'ElideTerminationFixture\\\\\';
if ($feature) {
$run(\'cold-plain\',$base.\'Plain\',\'run\');
class_exists(Elide\\Runtime\\DefinitionPlan::class);
$run(\'warm-plain\',$base.\'Plain\',\'run\');
foreach ([\'Plain\'=>\'alternate\',\'ParentPlain\'=>\'run\',\'ChildPlain\'=>\'run\',\'TraitPlain\'=>\'traitRun\',\'Noisy\'=>\'run\',\'NoisyMethod\'=>\'run\',\'Excluded\'=>\'run\',\'MethodExcluded\'=>\'run\',\'ParentExcluded\'=>\'run\',\'ChildExcluded\'=>\'run\',\'Malformed\'=>\'run\'] as $class=>$method) $run($class,$base.$class,$method);
$run(\'method-case\',$base.\'Plain\',\'RUN\');
$run(\'class-case\',strtolower($base.\'Plain\'),\'run\');
$run(\'missing-method\',$base.\'Plain\',\'absent\');
$run(\'missing-class\',$base.\'Absent\',\'run\');
$run(\'leading-slash\',\'\\\\\'.$base.\'Plain\',\'run\');
$run(\'override-warm\',$base.\'Plain\',\'run\',new ElideTerminationFixture\\OverrideProbe);
$run(\'override-positive\',$base.\'Excluded\',\'run\',new ElideTerminationFixture\\OverrideProbe);
class_exists(ElideTerminationFixture\\DynamicController::class);
$GLOBALS[\'dynamic\']=\'first\'; $run(\'dynamic-first\',$base.\'DynamicController\',\'run\');
$GLOBALS[\'dynamic\']=\'second\'; $run(\'dynamic-second\',$base.\'DynamicController\',\'run\');
// Late namespace replacement must make the guarded prefix fall back.
if ($variant !== \'active-helper\') eval(\'namespace Illuminate\\\\Support; function array_filter($items, $callback=null, $mode=0) { $GLOBALS["events"][]="late-array-filter"; return \\\\array_filter($items,$callback,$mode); }\');
$run(\'late-helper\',$base.\'Plain\',\'run\');
} else {
    foreach ([\'ordinary\'=>[], \'one\'=>[\'one\'], \'two\'=>[\'one\',\'two\']] as $key=>$excluded) {
        $route=new Illuminate\\Routing\\Route(\'GET\',\'/\',[ElideTerminationFixture\\Plain::class,\'run\']);
        foreach($excluded as $name) $route->withoutMiddleware($name);
        $out[$key]=[\'result\'=>$route->excludedMiddleware()];
    }
}
restore_error_handler();
$routeFile=(new ReflectionClass(Illuminate\\Routing\\Route::class))->getFileName();
$owned=$mode === \'compiled\' && $routeFile === __DIR__.\'/.elide/framework/Route.php\';
if ($mode === \'compiled\') \\Elide\\Runtime\\Artifact::verify(__DIR__.\'/.elide\');
$definitions=$owned ? (new ReflectionProperty(Illuminate\\Routing\\Route::class,\'__elideEmptyExclusionDefinitions\'))->getValue() : [];
$status = function_exists(\'opcache_get_status\') ? opcache_get_status(false) : false;
$jit = is_array($status) ? ($status[\'jit\'] ?? []) : [];
$runtime = [\'php\'=>PHP_VERSION,\'opcache_cli\'=>ini_get(\'opcache.enable_cli\'),\'jit_config\'=>ini_get(\'opcache.jit\'),\'jit_buffer_size\'=>ini_get(\'opcache.jit_buffer_size\'),\'jit_enabled\'=>$jit[\'enabled\'] ?? false,\'jit_on\'=>$jit[\'on\'] ?? false];
echo json_encode([\'runtime\'=>$runtime,\'cases\'=>$out,\'definitions\'=>$definitions,\'hits\'=>$GLOBALS[\'elidePrivateExclusionHits\'] ?? 0,\'route_owned\'=>$owned],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\\n";
');
    $sourceCoordinates = [];
    if ($feature) {
        $finder = new NodeFinder;
        $nativeMethod = NativeMethod::read(Route::class, 'attributeProvidedControllerMiddlewareExclusions');
        $methods = [$nativeMethod];
        if ($enabled) {
            $ownedMethod = $finder->findFirst(Syntax::file($root.'/.elide/framework/Route.php'), static fn ($node) => $node instanceof ClassMethod && $node->name->toString() === 'attributeProvidedControllerMiddlewareExclusions');
            if ($ownedMethod === null) {
                throw new RuntimeException('Owned exclusion method is missing.');
            }
            $methods[] = $ownedMethod;
        }
        foreach ($methods as $method) {
            $closures = $finder->findInstanceOf($method, Closure::class);
            if (count($closures) !== 1) {
                throw new RuntimeException('Exclusion closure source coordinate is ambiguous.');
            }
            $sourceCoordinates['Illuminate\\Routing\\Route::{closure:Illuminate\\Routing\\Route::attributeProvidedControllerMiddlewareExclusions():'.$closures[0]->getStartLine().'}'] = 'Illuminate\\Routing\\Route::{closure:Illuminate\\Routing\\Route::attributeProvidedControllerMiddlewareExclusions():<verified-source-line>}';
        }
    }
    $checks['closure_source_coordinates'] = array_keys($sourceCoordinates);
    $normalize = static function (array $result) use ($sourceCoordinates): array {
        $walk = static function (mixed $value) use (&$walk, $sourceCoordinates): mixed {
            if (is_array($value)) {
                return array_map($walk, $value);
            }
            if (is_string($value)) {
                return strtr($value, $sourceCoordinates);
            }

            return $value;
        };

        return $walk($result);
    };
    foreach (['ordinary', 'active-helper', 'substitute', 'preloaded-route'] as $variant) {
        $native = $invoke('native', $variant);
        $compiled = $invoke('compiled', $variant);
        if ($normalize($native['cases']) !== $normalize($compiled['cases'])) {
            throw new RuntimeException('Route exclusion behavioral parity failed: '.$variant);
        }
        if ($enabled && $variant !== 'preloaded-route' && ! $compiled['route_owned']) {
            throw new RuntimeException('Owned Route did not activate.');
        }
        if ((! $enabled || $variant === 'preloaded-route') && $compiled['route_owned']) {
            throw new RuntimeException('Unsupported Route overlay activated.');
        }
        if ($enabled && $variant === 'ordinary') {
            foreach (['Illuminate\\Support\\Collection', 'Illuminate\\Support\\Arr', 'Illuminate\\Routing\\Attributes\\Controllers\\WithoutMiddleware', 'ElideTerminationFixture\\Plain'] as $class) {
                if (($compiled['definitions'][$class] ?? null) !== true) {
                    throw new RuntimeException('Warm immutable definition was not accepted: '.$class);
                }
            }
            if ($counted && $compiled['hits'] !== 6) {
                throw new RuntimeException('Instrumented branch count was not exactly six.');
            }
        }
        if ($enabled && $variant === 'active-helper' && $compiled['definitions'] !== []) {
            throw new RuntimeException('Active helper bypassed fallback.');
        }
        if ($enabled && $variant === 'substitute' && ($compiled['definitions']['Illuminate\\Support\\Collection'] ?? null) !== false) {
            throw new RuntimeException('Substituted Collection was accepted.');
        }
        if (ini_get('opcache.enable_cli') === '1' && ini_get('opcache.jit') === 'tracing'
            && (! $compiled['runtime']['jit_enabled'] || ! $compiled['runtime']['jit_on'])) {
            throw new RuntimeException('Tracing JIT was requested but not active in the child.');
        }
        $checks[$variant] = ['cases' => count($compiled['cases']), 'definitions' => $compiled['definitions'], 'hits' => $compiled['hits'], 'parity' => true, 'runtime' => $compiled['runtime']];
    }
    if ($enabled && str_contains(file_get_contents($root.'/.elide/framework/Route.php'), '$__elidePlainActions')) {
        foreach (['action-ordinary', 'action-helper', 'action-late', 'action-substitute'] as $variant) {
            $native = $invoke('native', $variant);
            $compiled = $invoke('compiled', $variant);
            $expected = in_array($variant, ['action-ordinary', 'action-late'], true);
            if ($native['cases'] !== $compiled['cases'] || $compiled['ready'] !== $expected || $native['ready']) {
                throw new RuntimeException('Controller callback shortcut mismatch: '.$variant);
            }
            $checks[$variant] = ['ready' => $expected, 'parity' => true];
        }
    }
    // Rejected generated-byte mutation must not be hidden by metadata caching.
    $target = $root.'/.elide/'.($enabled ? 'framework/Route.php' : 'framework/Controller.php');
    $original = file_get_contents($target);
    Filesystem::write($target, $original."\n// altered generated bytes\n");
    try {
        Artifact::verify($root.'/.elide');
        throw new RuntimeException('Generated mutation was accepted.');
    } catch (RuntimeException $error) {
        if (! str_starts_with($error->getMessage(), 'Generated artifact changed:')) {
            throw $error;
        } $checks['generated_tamper_rejected'] = $error->getMessage();
    }
    Filesystem::write($target, $original);
    $input = $root.'/app/Fixtures.php';
    $original = file_get_contents($input);
    Filesystem::write($input, $original."\n// altered input bytes\n");
    try {
        Artifact::verify($root.'/.elide');
        throw new RuntimeException('Source mutation was accepted.');
    } catch (RuntimeException $error) {
        if (! str_starts_with($error->getMessage(), 'Build is stale: source changed:')) {
            throw $error;
        } $checks['source_tamper_rejected'] = $error->getMessage();
    }
    Filesystem::write($input, $original);
    Artifact::verify($root.'/.elide');
    $result = ['php' => PHP_VERSION, 'laravel' => Application::VERSION, 'stock_helpers' => $stock, 'feature_protocol' => $feature, 'feature_enabled' => $enabled, 'counted_instrumentation' => $counted, 'root' => $root, 'checks' => $checks];
    Filesystem::write($root.'/summary.json', json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),"\n";
} finally {
    if (! $keep && is_dir($root)) {
        Filesystem::remove($root);
    }
}
