<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\BuildStore;
use Elide\Support\Filesystem;

if (($argv[1] ?? null) === '--worker') {
    [$root, $mode] = array_slice($argv, 2);
    if ($mode === 'candidate') {
        require $root.'/.elide/autoload.php';
    }
    $defaults = ['pcre.backtrack_limit' => '1000000', 'pcre.recursion_limit' => '100000', 'pcre.jit' => '1'];
    $settings = [
        'default' => [],
        'backtrack-zero' => ['pcre.backtrack_limit' => '0'],
        'restore-after-backtrack' => [],
        'backtrack-one' => ['pcre.backtrack_limit' => '1'],
        'backtrack-ten' => ['pcre.backtrack_limit' => '10'],
        'depth-zero' => ['pcre.recursion_limit' => '0', 'pcre.jit' => '0'],
        'depth-one' => ['pcre.recursion_limit' => '1', 'pcre.jit' => '0'],
        'depth-five' => ['pcre.recursion_limit' => '5', 'pcre.jit' => '0'],
        'jit-off' => ['pcre.jit' => '0'],
        'restore-after-jit' => [],
    ];
    $formats = ['YYYY-MM-DD[T]HH:mm:ss.SSSSSS[Z]', 'YYYY-MM-DD[T]HH:mm:ss.SSSSSSZ', 'YYYYYY-MM-DD[T]HH:mm:ss.SSSSSS[Z]', 'YYYYYY-MM-DD[T]HH:mm:ss.SSSSSSZ'];
    $warnings = [];
    set_error_handler(static function ($level, $message) use (&$warnings): bool {
        $warnings[] = [$level, $message];

        return true;
    });
    $results = [];
    foreach (['Carbon\\Carbon', 'Carbon\\CarbonImmutable'] as $class) {
        $date = new $class('2024-01-02T03:04:05.123456+05:45');
        foreach ($defaults as $key => $value) {
            ini_set($key, $value);
        }
        for ($i = 0; $i < 3; $i++) {
            $date->isoFormat($formats[0]);
        }
        foreach ($settings as $label => $overrides) {
            foreach (['none', 'internal-error', 'bad-utf8'] as $seed) {
                foreach ($formats as $index => $format) {
                    foreach ($defaults as $key => $value) {
                        ini_set($key, $value);
                    }
                    if ($seed === 'internal-error') {
                        @preg_match('/[/', '');
                    } elseif ($seed === 'bad-utf8') {
                        @preg_match('//u', "\xff");
                    } else {
                        preg_match('//', '');
                    }
                    foreach ($overrides + $defaults as $key => $value) {
                        if (ini_set($key, $value) === false) {
                            throw new RuntimeException('PCRE test setting cannot be changed: '.$key);
                        }
                    }
                    $before = preg_last_error();
                    $warnings = [];
                    $value = $date->isoFormat($format, 'original context remains live');
                    $results[$class.'/'.$label.'/'.$seed.'/'.$index] = [
                        'before' => $before,
                        'value' => $value,
                        'after' => preg_last_error(),
                        'message' => preg_last_error_msg(),
                        'warnings' => $warnings,
                    ];
                }
            }
        }
    }
    restore_error_handler();
    foreach ($defaults as $key => $value) {
        ini_set($key, $value);
    }
    preg_match('//', '');
    $proof = [];
    foreach (['Carbon\\Carbon', 'Carbon\\CarbonImmutable'] as $class) {
        $method = new ReflectionMethod($class, 'isoFormat');
        $statics = $method->getStaticVariables();
        $proof[$class] = ['file' => $method->getFileName(), 'warmed' => $statics['__elideCarbonWarmed'] ?? null, 'accepted' => $statics['__elideCarbonPolicies'][$class] ?? null];
    }
    echo json_encode(['results' => $results, 'proof' => $proof, 'jit' => opcache_get_status(false)['jit']['on'] ?? false], JSON_THROW_ON_ERROR);
    exit;
}

$root = sys_get_temp_dir().'/elide-carbon-pcre-'.bin2hex(random_bytes(6));
mkdir($root.'/app', 0700, true);
$root = realpath($root);
try {
    $manifest = (new Compiler)->run(new Configuration($root, passes: ['models']));
    $compiled = isset($manifest['framework_overlays']['Carbon\\Traits\\Date']);
    $execute = static function (string $mode) use ($root): array {
        $command = [PHP_BINARY];
        foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $key) {
            $command = [...$command, '-d', $key.'='.ini_get($key)];
        }
        $process = proc_open([...$command, __FILE__, '--worker', $root, $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start PCRE parity worker.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0 || $stderr !== '') {
            throw new RuntimeException('PCRE worker failed: '.$stderr.$stdout);
        }

        return json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
    };
    $native = $execute('native');
    $candidate = $execute('candidate');
    if ($native['results'] !== $candidate['results'] || $native['jit'] !== $candidate['jit']) {
        $different = array_keys(array_filter($native['results'], static fn ($value, $key) => $value !== ($candidate['results'][$key] ?? null), ARRAY_FILTER_USE_BOTH));
        throw new RuntimeException('Carbon PCRE observable-state mismatch: '.implode(', ', array_slice($different, 0, 8)));
    }
    if ($native['jit'] !== (opcache_get_status(false)['jit']['on'] ?? false)) {
        throw new RuntimeException('PCRE parity workers did not inherit JIT settings.');
    }
    if ($compiled) {
        foreach ($candidate['proof'] as $proof) {
            if ($proof['file'] !== $root.'/.elide/framework/CarbonDate.php' || $proof['warmed'] !== true || $proof['accepted'] !== true) {
                throw new RuntimeException('PCRE regression did not activate the owned numeric formatter.');
            }
        }
    }
    echo 'PASS: Carbon '.($compiled ? 'owned numeric formatter' : 'unsupported native fallback').', '.count($native['results'])." PCRE output/error/message/warning comparisons, prior errors, live limits, JIT settings and restoration.\n";
} finally {
    if (is_dir($root.'/.elide')) {
        BuildStore::clean($root, '.elide');
    }
    Filesystem::remove($root);
}
