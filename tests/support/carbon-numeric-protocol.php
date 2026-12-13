<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Composer\Autoload\ClassLoader;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\Filesystem;

if (($argv[1] ?? null) === '--prepare') {
    [$root, $case] = array_slice($argv, 2);
    $native = null;
    foreach (ClassLoader::getRegisteredLoaders() as $loader) {
        if (($file = $loader->findFile('Carbon\\Traits\\Timestamp')) !== false) {
            $native = file_get_contents($file);
            break;
        }
    }
    if ($native === null) {
        throw new RuntimeException('Native Carbon Timestamp source is missing.');
    }
    $variant = str_replace('conditional-', '', $case);
    $field = str_starts_with($variant, 'property-') ? substr($variant, 9) : null;
    $addition = match ($variant) {
        'offset' => 'public function getOffset(): int { foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) { if (($frame["function"] ?? null) === "getOffsetString") { return ($frame["line"] ?? 0) * 60; } } return parent::getOffset(); }',
        'timestamp' => 'public function getTimestamp(): int { $GLOBALS["timestamp_calls"][]="user"; return parent::getTimestamp(); }',
        'public-hook' => 'public int $elidePublicProbe { get { $GLOBALS["public_hook_calls"][]="getter"; return 1; } }',
        'seconds-zero' => 'public const SECONDS_PER_MINUTE=0;',
        'minutes-zero' => 'public const MINUTES_PER_HOUR=0;',
        'unused' => 'public function unusedProtocolProbe(): string { return "unused"; }',
        default => $field === null ? '' : 'protected $'.$field.' = '.['year' => 2024, 'second' => 5, 'micro' => 123456][$field].';',
    };
    $position = strrpos($native, '}');
    $changed = substr_replace($native, $addition."\n", $position, 0);
    if (str_starts_with($case, 'conditional-')) {
        $position = strpos($native, 'trait Timestamp');
        $changed = substr($native, 0, $position).'if (\\defined("ELIDE_CARBON_PROTOCOL_VARIANT")) { '.substr($changed, $position).' } else { '.substr($native, $position).' }';
    }
    file_put_contents($root.'/Timestamp.php', $changed);
    foreach (ClassLoader::getRegisteredLoaders() as $loader) {
        $loader->addClassMap(['Carbon\\Traits\\Timestamp' => $root.'/Timestamp.php']);
    }
    $manifest = (new Compiler)->run(new Configuration($root, passes: ['models']));
    echo json_encode(['compiled' => isset($manifest['framework_overlays']['Carbon\\Traits\\Date'])], JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? null) === '--consume') {
    [$root, $case, $mode] = array_slice($argv, 2);
    if (str_starts_with($case, 'conditional-')) {
        define('ELIDE_CARBON_PROTOCOL_VARIANT', true);
    }
    foreach (ClassLoader::getRegisteredLoaders() as $loader) {
        $loader->addClassMap(['Carbon\\Traits\\Timestamp' => $root.'/Timestamp.php']);
    }
    if ($mode === 'candidate') {
        require $root.'/.elide/autoload.php';
    }
    if ($case === 'padding-before') {
        define('Carbon\\Traits\\STR_PAD_LEFT', 'bad');
    }
    $results = [];
    $policies = [];
    foreach (['Carbon\\Carbon', 'Carbon\\CarbonImmutable'] as $class) {
        $date = new $class('2024-01-02T03:04:05.123456Z');
        for ($index = 0; $index < 3; $index++) {
            try {
                $date->isoFormat('YYYY-MM-DD[T]HH:mm:ss.SSSSSS[Z]');
            } catch (Throwable) {
                // The before-padding case must retain the native cold failure too.
            }
        }
        if ($case === 'padding-after' && ! defined('Carbon\\Traits\\STR_PAD_LEFT')) {
            define('Carbon\\Traits\\STR_PAD_LEFT', 'bad');
        }
        $variant = str_replace('conditional-', '', $case);
        $field = str_starts_with($variant, 'property-') ? substr($variant, 9) : null;
        $property = $field === null ? null : new ReflectionProperty($class, $field);
        $property?->setValue($date, new stdClass);
        $warnings = [];
        set_error_handler(static function ($level, $message) use (&$warnings, $property, $date): bool {
            $frames = array_map(static fn ($frame) => [$frame['class'] ?? null, $frame['function'], $frame['line'] ?? null], debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));
            $warnings[] = [$level, $message, $frames];
            foreach ($frames as $frame) {
                if ($frame[1] === 'getPaddedUnit') {
                    $property?->setValue($date, $frame[2]);
                    break;
                }
            }

            return true;
        });
        try {
            $value = ['value' => $date->isoFormat('YYYY-MM-DD[T]HH:mm:ss.SSSSSSZ')];
        } catch (Throwable $error) {
            $value = ['error' => $error::class, 'message' => $error->getMessage(), 'frames' => array_map(static fn ($frame) => [$frame['class'] ?? null, $frame['function'], $frame['line'] ?? null], $error->getTrace())];
        } finally {
            restore_error_handler();
        }
        $results[$class] = [$value, $warnings, $GLOBALS['timestamp_calls'] ?? [], $GLOBALS['public_hook_calls'] ?? []];
        $policies[$class] = (new ReflectionMethod($class, 'isoFormat'))->getStaticVariables()['__elideCarbonPolicies'][$class] ?? null;
    }
    echo json_encode(['results' => $results, 'policies' => $policies, 'jit' => opcache_get_status(false)['jit']['on'] ?? false], JSON_THROW_ON_ERROR);
    exit;
}

$root = sys_get_temp_dir().'/elide-carbon-protocol-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
try {
    $flags = [];
    foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $name) {
        $flags[] = '-d';
        $flags[] = $name.'='.ini_get($name);
    }
    $expectedJit = opcache_get_status(false)['jit']['on'] ?? false;
    $execute = static function (array $arguments) use ($flags): array {
        $process = proc_open([PHP_BINARY, ...$flags, __FILE__, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0 || $stderr !== '') {
            throw new RuntimeException('Carbon protocol child failed: '.$stderr.$stdout);
        }

        return json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
    };
    $supported = null;
    $cases = ['baseline', 'unused', 'offset', 'timestamp', 'property-year', 'property-second', 'property-micro', 'seconds-zero', 'minutes-zero', 'public-hook',
        'conditional-offset', 'conditional-timestamp', 'conditional-property-year', 'conditional-property-second', 'conditional-property-micro', 'conditional-seconds-zero', 'conditional-minutes-zero', 'conditional-public-hook', 'padding-before', 'padding-after'];
    foreach ($cases as $case) {
        $directory = $root.'/'.$case;
        mkdir($directory, 0700);
        mkdir($directory.'/app');
        $compiled = $execute(['--prepare', $directory, $case])['compiled'];
        if ($case === 'baseline') {
            $supported = $compiled;
        }
        $eligible = $case === 'baseline' || $case === 'unused' || str_starts_with($case, 'conditional-') || str_starts_with($case, 'padding-');
        if ($compiled !== ($supported && $eligible)) {
            throw new RuntimeException('Unexpected compile eligibility: '.$case);
        }
        $native = $execute(['--consume', $directory, $case, 'native']);
        $candidate = $execute(['--consume', $directory, $case, 'candidate']);
        if ($native['results'] !== $candidate['results'] || $native['jit'] !== $expectedJit || $candidate['jit'] !== $expectedJit) {
            throw new RuntimeException('Carbon protocol behavior/JIT mismatch: '.$case);
        }
        foreach ($candidate['policies'] as $policy) {
            if ($compiled && str_starts_with($case, 'conditional-') && $policy !== false) {
                throw new RuntimeException('Unexpected runtime member/constant policy: '.$case);
            }
            if ($compiled && in_array($case, ['baseline', 'unused'], true) && $policy !== true) {
                throw new RuntimeException('Positive Carbon protocol policy missing: '.$case);
            }
        }
    }
    echo "PASS: Carbon inherited C accessors, protected numeric shadows, conditional same-file members/constants, native errors, padding constants and irrelevant trait changes.\n";
} finally {
    Filesystem::remove($root);
}
