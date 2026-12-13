<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Elide\Compiler\Compiler;
use Elide\Compiler\FacadeCompiler;
use Elide\Runtime\DefinitionPlan;
use Fixture\Aliased;
use Fixture\Conventional;
use Fixture\Split;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;

require getcwd().'/vendor/autoload.php';
[$script, $root, $mode] = $argv;
if (! in_array($mode, ['build', 'native', 'compiled'], true)) {
    throw new RuntimeException('Unknown phase.');
}
spl_autoload_register(static function (string $name) use ($root) {
    if (str_starts_with($name, 'Elide\\')) {
        require $root.'/src/'.str_replace('\\', '/', substr($name, 6)).'.php';
    }
}, true, true);
$overlay = $root.'/Facade.php';
if ($mode === 'compiled') {
    $file = realpath('vendor/laravel/framework/src/Illuminate/Support/Facades/Facade.php');
    require $overlay;
    DefinitionPlan::framework($file, $overlay);
    DefinitionPlan::sources([], $root, $root);
}
if ($mode === 'build') {
    file_put_contents($root.'/Simple.php', <<<'SOURCE'
<?php namespace Fixture;
class Conventional extends \Illuminate\Support\Facades\Facade { protected static function getFacadeAccessor(){return 'right';} }
trait One {protected static function key(){return 'right';}} class Other {protected static function getFacadeAccessor(){return 'decoy';}}
class Aliased extends Conventional {use One {key as getFacadeAccessor;}}
SOURCE);
    file_put_contents($root.'/Origin.php', <<<'SOURCE'
<?php namespace Fixture; trait Two {protected static function key(){return 'right';}} if(false){class Split {protected static function getFacadeAccessor(){return 'decoy';}}}
SOURCE);
    file_put_contents($root.'/Consumer.php', <<<'SOURCE'
<?php namespace Fixture; class Split extends Conventional {use Two {key as getFacadeAccessor;}}
SOURCE);
}
require $root.'/Simple.php';
require $root.'/Origin.php';
require $root.'/Consumer.php';
class DecoyRoot extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'decoy';
    }
}
class ExampleService
{
    public function __construct(public string $value) {}

    public function name(): string
    {
        return $this->value;
    }
}

$targets = [Conventional::class, Aliased::class, Split::class];
$results = [];
if ($mode === 'build') {
    $proxies = [];
    foreach ($targets as $class) {
        $proxies[$class] = ['class' => $class, 'methods' => ['name' => true]];
    }
    $artifact = (new FacadeCompiler)->compile($proxies, $root);
    $text = $artifact['files']['framework/Facade.php'];
    if (! str_contains($text, '$__elideFacadeRoots')) {
        throw new RuntimeException('Missing specialization.');
    }
    file_put_contents($overlay, $text);
} else {
    $owner = (new ReflectionMethod(Facade::class, '__callStatic'))->getFileName();
    $expected = $mode === 'compiled' ? $overlay : realpath('vendor/laravel/framework/src/Illuminate/Support/Facades/Facade.php');
    if ($owner !== $expected) {
        throw new RuntimeException('Unexpected facade owner.');
    }
    foreach ([1, 2] as $generation) {
        $app = new Container;
        $app->instance('right', new ExampleService('right'.$generation));
        $app->instance('decoy', new ExampleService('decoy'.$generation));
        Facade::setFacadeApplication($app);
        Facade::clearResolvedInstances();
        if (DecoyRoot::name() !== 'decoy'.$generation) {
            throw new RuntimeException('Unprimed decoy.');
        }
        $results[] = array_map(static fn ($class) => $class::name(), $targets);
    }
}

$format = Compiler::FORMAT;
foreach (get_declared_classes() as $class) {
    if (str_starts_with($class, 'Elide\\') && ! str_starts_with((new ReflectionClass($class))->getFileName(), $root.'/src/')) {
        throw new RuntimeException('Elide source escaped the pinned checkout.');
    }
}
echo json_encode([
    'mode' => $mode,
    'format' => $format,
    'php' => PHP_VERSION,
    'framework' => InstalledVersions::getReference('laravel/framework'),
    'parser' => InstalledVersions::getReference('nikic/php-parser'),
    'results' => $results,
], JSON_THROW_ON_ERROR), "\n";
