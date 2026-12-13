<?php

declare(strict_types=1);

namespace Illuminate\Container;

use App\ElideProbe\Alpha;
use App\ElideProbe\Beta;
use App\ElideProbe\Leaf;
use App\ElideProbe\Port;
use App\ElideProbe\ProbeFacade;
use App\ElideProbe\Root;
use Elide\Compiler\Compiler;
use Elide\Runtime\Artifact;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

// A stock helper opt-in could bypass this binding. The default must preserve it.
function array_pop(array &$array): mixed
{
    $value = \array_pop($array);
    if ($value === Root::class && debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'] === 'build') {
        $GLOBALS['defaultPops']++;
    }

    return $value;
}

function ensure(bool $condition, string $description): void
{
    if (! $condition) {
        throw new RuntimeException($description);
    }
}

$mode = $argv[1];
$root = getcwd();
require $root.'/vendor/autoload.php';
ensure((new ReflectionClass(Compiler::class))->getFileName() === $root.'/vendor/0x15f/elide/src/Compiler/Compiler.php', 'Unexpected compiler owner.');
ensure((require $root.'/elide.php') === [
    'sources' => ['app'], 'output' => '.elide', 'passes' => ['container', 'facades'], 'classes' => [], 'intrinsics' => [],
], 'Unexpected init configuration.');

$GLOBALS['defaultHits'] = [];
$GLOBALS['defaultPops'] = 0;
$directory = $mode === 'diagnostic' ? '.elide-defaults-diagnostic' : '.elide';
if ($mode === 'preloaded') {
    ensure(class_exists(Container::class) && class_exists(Facade::class), 'Cannot preload the framework.');
}
if ($mode === 'native') {
    $app = new Application($root);
} else {
    require $root.'/'.$directory.'/autoload.php';
    $app = new \Elide\Generated\Application($root);
    Artifact::verify($root.'/'.$directory, autoloadFramework: false);
}

$generated = in_array($mode, ['production', 'diagnostic'], true);
$owners = [];
foreach (['Container' => [Container::class, 'fireResolvingCallbacks', 'Container/Container.php'],
    'Facade' => [Facade::class, '__callStatic', 'Support/Facades/Facade.php']] as $key => [$class, $method, $source]) {
    $expected = $generated ? $directory.'/framework/'.$key.'.php' : 'vendor/laravel/framework/src/Illuminate/'.$source;
    $file = (new ReflectionMethod($class, $method))->getFileName();
    ensure($file === $root.'/'.$expected, 'Unexpected framework method owner for '.$key);
    $owners[$key] = ['origin' => $generated ? $mode : 'native', 'sha256' => hash_file('sha256', $file)];
}
ensure((new ReflectionMethod($app, 'build'))->getDeclaringClass()->getName() === Container::class, 'Unexpected constructor specialization.');
Facade::setFacadeApplication($app);
Facade::clearResolvedInstances();
$app->bind(Port::class, Alpha::class);
$app->bind('elide.probe', Alpha::class);
$values = [];
$values['direct'] = $app->make(Root::class)->value();
$values['cold'] = ProbeFacade::value();
$values['warm'] = ProbeFacade::value();
ProbeFacade::swap(new Beta);
$values['swapped'] = ProbeFacade::value();
$method = 'fallbackValue';
$values['unknown'] = ProbeFacade::{$method}();
$app->bind('elide.probe', Alpha::class);
Facade::clearResolvedInstance('elide.probe');
$values['rebound'] = ProbeFacade::value();

$events = [];
$app->resolving(Root::class, static function (Root $object) use (&$events): void {
    $events[] = ['resolving', $object->value()];
});
$app->afterResolving(Root::class, static function (Root $object) use (&$events): void {
    $events[] = ['after', $object->value()];
});
$app->bind(Port::class, Beta::class);
$values['override'] = $app->makeWith(Root::class, ['leaf' => new Leaf('override')])->value();
$values['recovery'] = $app->make(Root::class)->value();
echo json_encode([
    'values' => $values, 'events' => $events, 'namespace_pops' => $GLOBALS['defaultPops'],
    'owners' => $owners, 'hits' => $GLOBALS['defaultHits'],
    'php' => PHP_VERSION, 'framework' => Application::VERSION,
], JSON_THROW_ON_ERROR), PHP_EOL;
