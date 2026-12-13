<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Generated\Container;
use Elide\Support\Filesystem;
use MethodHelperBindingFixture\Target;

if (($argv[1] ?? '') === 'child') {
    $root = $argv[2];
    $mode = $argv[3];
    $helper = $argv[4];
    $when = $argv[5];
    require $root.'/app/Target.php';
    if ($mode === 'stock') {
        require $root.'/.stock/autoload.php';
    } elseif ($mode === 'compiled') {
        require $root.'/.elide/autoload.php';
    }
    $container = $mode !== 'native' ? new Container : new Illuminate\Container\Container;
    $target = new Target;
    if ($when === 'late') {
        if ($container->call([$target, 'answer']) !== []) {
            throw new RuntimeException('Expected an unmodified call before installing the late helper.');
        }
    }
    $GLOBALS['method_helper_effects'] = 0;
    $body = $helper === 'array_merge' ? 'function array_merge(...$arrays)' : 'function array_values($array)';
    eval('namespace Illuminate\\Container; '.$body.' { $GLOBALS["method_helper_effects"]++; return ["helper-value"]; }');
    $result = $container->call([$target, 'answer']);
    echo json_encode([$result, $GLOBALS['method_helper_effects']], JSON_THROW_ON_ERROR);
    exit;
}

$root = sys_get_temp_dir().'/elide-method-helper-binding-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
try {
    Filesystem::write($root.'/app/Target.php', '<?php namespace MethodHelperBindingFixture; final class Target { public function answer() { return func_get_args(); } }');
    require $root.'/app/Target.php';
    (new Compiler)->run(new Configuration($root, classes: [Target::class], passes: ['container', 'methods'], output: '.stock', intrinsics: ['framework.stock-helpers']));
    $manifest = (new Compiler)->run(new Configuration($root, classes: [Target::class], passes: ['container', 'methods']));
    if (! array_filter($manifest['diagnostics'], static fn ($diagnostic) => $diagnostic->pass === 'methods' && $diagnostic->symbol === 'namespace-helper-binding' && $diagnostic->status === 'fallback')) {
        throw new RuntimeException('Ordinary method compilation must report native helper binding fallback.');
    }
    foreach (['array_merge', 'array_values'] as $helper) {
        foreach (['early', 'late'] as $when) {
            $rows = [];
            $checkStock = $when === 'early';
            foreach ($checkStock ? ['native', 'compiled', 'stock'] : ['native', 'compiled'] as $mode) {
                $command = [PHP_BINARY];
                foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $option) {
                    $command = [...$command, '-d', $option.'='.ini_get($option)];
                }
                $process = proc_open([...$command, __FILE__, 'child', $root, $mode, $helper, $when], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                $output = stream_get_contents($pipes[1]);
                $error = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                if (proc_close($process) !== 0 || $error !== '') {
                    throw new RuntimeException($helper.' '.$when.' '.$mode.': '.$error.$output);
                }
                $rows[$mode] = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
            }
            if ($rows['native'] !== $rows['compiled'] || ($checkStock && $rows['native'] !== $rows['stock'])) {
                throw new RuntimeException($helper.' '.$when.' binding differs: '.json_encode($rows));
            }
            // A warmed namespace lookup can bind differently with OPcache. Require
            // the exact native result and effect count for either binding outcome.
            $intercepted = $rows['native'][0] === ['helper-value'] && $rows['native'][1] > 0;
            if (! $intercepted && ! ($when === 'late' && $rows['native'] === [[], 0])) {
                throw new RuntimeException($helper.' '.$when.' unexpected native binding: '.json_encode($rows));
            }
        }
    }
    echo "PASS: native/compiled method helper effects and first-call binding match in ordinary and stock-helper probes.\n";
} finally {
    Filesystem::remove($root);
}
