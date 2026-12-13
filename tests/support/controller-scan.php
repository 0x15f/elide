<?php

declare(strict_types=1);

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\Filesystem;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Routing\ControllerDispatcher;
use Illuminate\Support\Arr;

class ScanRecord
{
    public function __construct(public int $id = 7) {}
}
class ScanChild extends ScanRecord {}
class ScanAction
{
    public function resolve(ScanRecord $item, ScanRecord $same, ?ScanRecord $optional = null) {}

    public function unknown(MissingScanInterface $missing) {}
}

if (($argv[1] ?? '') === 'worker') {
    [, , $root, $mode, $scenario] = $argv;
    if ($scenario === 'global') {
        eval('function value($v, ...$args) { $GLOBALS["events"][] = "global"; return $v === null ? 1 : $v; }');
    }
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    if ($mode === 'compiled') {
        require $root.'/.elide/autoload.php';
    }
    $events = [];
    if ($scenario === 'substitute') {
        eval('namespace Illuminate\Support; class Arr { public static function first($items, $predicate) { $GLOBALS["events"][] = "substitute"; return 1; } }');
    }
    if ($scenario === 'value') {
        eval('namespace Illuminate\Support; function value($v) { $GLOBALS["events"][] = "value"; return 1; }');
    }
    if ($scenario === 'null') {
        eval('namespace Illuminate\Routing; function is_null($v) { $GLOBALS["events"][] = "null"; return false; }');
    }
    if ($scenario === 'predicate') {
        eval('namespace Illuminate\Support; function array_find_key($items, $predicate) { $GLOBALS["events"][] = "predicate"; return null; }');
    }
    $dispatcher = $mode === 'compiled' ? Elide\Generated\ControllerDispatcher::class : ControllerDispatcher::class;
    if ($scenario === 'override') {
        eval('class ScanOverride extends '.$dispatcher.' { protected function alreadyInParameters($class, array $parameters) { $GLOBALS["events"][] = "override"; return true; } }');
        $dispatcher = ScanOverride::class;
    }
    if ($scenario !== 'cold') {
        class_exists(Arr::class);
    }
    spl_autoload_register(static function ($class) {
        if (in_array($class, [Arr::class, 'MissingScanInterface'], true)) {
            $GLOBALS['events'][] = $class;
        }
    }, true, true);
    $container = new Container;
    $container->bind(ScanRecord::class, static function () {
        $GLOBALS['events'][] = 'make';

        return new ScanRecord;
    });
    $instance = new $dispatcher($container);
    $method = new ReflectionMethod($dispatcher, 'resolveClassMethodDependencies');
    $target = new ScanAction;
    $bound = new ScanChild(31);
    $values = [];
    // A retained foreach variable would delay release after the caller drops a bound model.
    $ephemeral = new ScanChild(44);
    $weak = WeakReference::create($ephemeral);
    $result = $method->invoke($instance, [$ephemeral], $target, 'resolve');
    unset($result, $ephemeral);
    if ($weak->get() !== null) {
        throw new RuntimeException('Route parameter escaped the call.');
    }
    if ($mode === 'compiled' && $scenario === 'cold' && (new ReflectionProperty($dispatcher, '__elideScan'))->getValue() !== null) {
        throw new RuntimeException('A cold binding scan bypassed autoload.');
    }
    foreach ([[], ['record' => &$bound], [null, false, 2, new stdClass, $bound], []] as $params) {
        $values[] = $method->invoke($instance, $params, $target, 'resolve');
    }
    try {
        $method->invoke($instance, [], $target, 'unknown');
    } catch (Throwable $error) {
        $values[] = [$error::class, $error->getMessage()];
    }
    if ($mode === 'compiled') {
        $active = (new ReflectionProperty(Elide\Generated\ControllerDispatcher::class, '__elideScan'))->getValue();
        if (($active === true) !== in_array($scenario, ['cold', 'warm'], true)) {
            throw new RuntimeException('Unexpected binding scan policy: '.$scenario);
        }
    }
    echo json_encode([$values, $events], JSON_THROW_ON_ERROR);
    exit;
}

require_once dirname(__DIR__, 2).'/vendor/autoload.php';
$root = sys_get_temp_dir().'/elide-scan-'.bin2hex(random_bytes(6));
mkdir($root.'/app', 0700, true);
try {
    (new Compiler)->run(new Configuration($root, output: '.guarded', classes: [ScanAction::class], passes: ['controllers']));
    if (str_contains(file_get_contents($root.'/.guarded/ControllerDispatcher.php'), '$elideBound')) {
        throw new RuntimeException('Binding scans require stock helper namespaces.');
    }
    (new Compiler)->run(new Configuration($root, classes: [ScanAction::class], passes: ['controllers'], intrinsics: ['framework.stock-helpers']));
    if (! str_contains(file_get_contents($root.'/.elide/ControllerDispatcher.php'), '$elideBound')) {
        if (in_array(Application::VERSION, ['12.77.0', '13.46.0'], true)) {
            throw new RuntimeException('Missing generated binding scan.');
        }
        echo "SKIP unsupported SDK for binding scan.\n";

        return;
    }
    foreach (['cold', 'warm', 'substitute', 'null', 'value', 'predicate', 'global', 'override'] as $scenario) {
        $rows = [];
        foreach (['native', 'compiled'] as $mode) {
            $command = [PHP_BINARY];
            foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $option) {
                $command = [...$command, '-d', $option.'='.ini_get($option)];
            }
            $child = proc_open([...$command, __FILE__, 'worker', $root, $mode, $scenario], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $rows[$mode] = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($child) || $errors !== '' || $rows[$mode] === '') {
                throw new RuntimeException($scenario.' '.$mode.' '.$errors.$rows[$mode]);
            }
        }
        if ($rows['native'] !== $rows['compiled']) {
            throw new RuntimeException($scenario.' '.json_encode($rows));
        }
    }
    echo "PASS: controller binding scan handles cold loads, helper overrides, missing classes, bindings and subclasses.\n";
} finally {
    Filesystem::remove($root);
}
