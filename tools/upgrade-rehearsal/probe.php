<?php

declare(strict_types=1);

use App\ElideProbe\Alpha;
use App\ElideProbe\Beta;
use App\ElideProbe\Late;
use App\ElideProbe\Port;
use App\ElideProbe\ProbeFacade;
use App\ElideProbe\Read;
use App\ElideProbe\Root;
use Composer\InstalledVersions;
use Elide\Compiler\Compiler;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;

function check(bool $valid, string $message): void
{
    if (! $valid) {
        throw new RuntimeException($message);
    }
}

function emit(array $row): void
{
    echo json_encode($row, JSON_THROW_ON_ERROR), "\n";
    fflush(STDOUT);
}

function owner(string $path, string $relative): string
{
    global $root, $manifest;
    check($path === $root.'/'.$relative, 'Source owner mismatch for '.$relative);
    $digest = hash_file('sha256', $path);
    if (str_starts_with($relative, '.elide/')) {
        check($manifest['artifacts'][substr($relative, 7)] === $digest, 'Generated source mismatch.');
    }

    return $digest;
}

[$script, $path, $mode] = $argv;
$root = realpath($path);
check($root !== false, 'Unresolved release.');
require $root.'/vendor/autoload.php';
$identity = [
    'release' => basename($root),
    'format' => Compiler::FORMAT,
    'compiler' => owner((new ReflectionClass(Compiler::class))->getFileName(), 'vendor/0x15f/elide/src/Compiler/Compiler.php'),
    'php' => PHP_VERSION,
    'framework' => ltrim(InstalledVersions::getPrettyVersion('laravel/framework'), 'v'),
];
if ($mode === 'reject') {
    $foreign = realpath($argv[3]);
    check($foreign !== false && $foreign !== $root, 'Expected a foreign release.');
    try {
        require $foreign.'/.elide/autoload.php';
    } catch (RuntimeException $error) {
        check($error->getMessage() === 'Build format/compiler changed; recompile the application.', 'Wrong rejection.');
        check(! defined('Elide\Generated\PROJECT_ROOT') && ! class_exists(Root::class, false), 'Partial activation.');
        owner((new ReflectionClass(Root::class))->getFileName(), 'app/ElideProbe/Root.php');
        emit($identity + ['rejected' => basename($foreign), 'reason' => $error->getMessage(), 'source' => 'native']);
        exit(0);
    }
    throw new RuntimeException('Foreign release activated.');
}
$compiled = $mode === 'compiled';
if ($compiled) {
    require $root.'/.elide/autoload.php';
    $manifest = json_decode(file_get_contents($root.'/.elide/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    check($manifest['format'] === Compiler::FORMAT && constant('Elide\Generated\PROJECT_ROOT') === $root, 'Wrong root.');
    $app = new Elide\Generated\Application($root);
} else {
    check($mode === 'native', 'Unexpected mode.');
    $app = new Application($root);
}

$owners = [];
foreach (['Container' => [Container::class, 'fireResolvingCallbacks', 'Container/Container.php'],
    'Facade' => [Facade::class, '__callStatic', 'Support/Facades/Facade.php']] as $name => [$class, $method, $file]) {
    $owners[$name] = owner((new ReflectionMethod($class, $method))->getFileName(),
        $compiled ? '.elide/framework/'.$name.'.php' : 'vendor/laravel/framework/src/Illuminate/'.$file);
}
$prefix = ($compiled ? '.elide/source/' : '').'app/ElideProbe/';
$owners['Root'] = owner((new ReflectionClass(Root::class))->getFileName(), $prefix.'Root.php');
Facade::clearResolvedInstances();
Facade::setFacadeApplication($app);
$app->bind(Port::class, Alpha::class);
$app->bind('elide.probe', Alpha::class);
$reader = new Read;
$values = [$app->make(Root::class)->value(), $reader->value(), $reader->value()];
ProbeFacade::swap(new Beta);
$values[] = $reader->value();
$app->bind('elide.probe', Alpha::class);
Facade::clearResolvedInstance('elide.probe');
$values[] = $reader->value();
check(! class_exists(Late::class, false), 'Late marker was already loaded.');
emit($identity + ['mode' => $mode, 'owners' => $owners, 'values' => $values]);

// Stay in the original process while the orchestrator changes the public link.
check(fgets(STDIN) === "resume\n", 'Missing release handoff.');
$late = new Late;
emit(['marker' => $late->release(), 'Late' => owner((new ReflectionClass($late))->getFileName(), $prefix.'Late.php'),
    'after' => [$app->make(Root::class)->value(), $reader->value()]]);
