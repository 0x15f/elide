<?php

use Composer\InstalledVersions;
use Elide\Generated\Application;

// Loaded after the frozen application worker's unchanged warmup and readiness checks.
function runtimeProof(): array
{
    $status = opcache_get_status(false);
    $jit = $status['jit'] ?? [];
    if (! ($status['opcache_enabled'] ?? false) || ! ($jit['on'] ?? false)
        || ! ($jit['enabled'] ?? false) || ($jit['kind'] ?? null) !== 5
        || ($jit['buffer_free'] ?? 0) <= 0 || $jit['buffer_free'] >= $jit['buffer_size']
        || ini_get('opcache.jit') !== 'tracing' || ini_get('opcache.jit_buffer_size') !== '64M'
        || ini_get('opcache.enable_cli') !== '1' || ini_get('opcache.file_update_protection') !== '0'
        || PHP_VERSION !== '8.5.13' || PHP_ZTS || PHP_OS_FAMILY !== 'Linux' || php_uname('m') !== 'x86_64'
        || phpversion('excimer') !== '1.2.6' || ! defined('EXCIMER_CPU')
        || InstalledVersions::getPrettyVersion('laravel/framework') !== 'v13.46.0') {
        throw new RuntimeException('Unexpected diagnostic runtime');
    }

    return ['opcache' => true, 'jit' => true, 'kind' => 'tracing', 'free_bytes' => $jit['buffer_free']];
}

// Retain public dependency and synthetic symbols only. Never serialize paths, arguments,
// raw closure names, anonymous classes, individual traces or timestamps.
function symbol(array $frame): string
{
    $class = $frame['class'] ?? '';
    if ($class !== '' && ! preg_match('~^(?:Illuminate|Elide|ApplicationBenchmark|Symfony|Carbon|Composer|Psr|Ramsey|League|Brick|Monolog|Dotenv|Egulias|GuzzleHttp|Doctrine|Nette|Laravel)(?:\\\\[a-zA-Z_][a-zA-Z_0-9]*)+$~D', $class)) {
        return '[other]';
    }
    $fn = $frame['function'] ?? '';
    if (str_starts_with($fn, '{closure') || isset($frame['closure_line'])) {
        $fn = '{closure}';
    } elseif (! preg_match('~^[a-zA-Z_][a-zA-Z_0-9]*$~D', $fn)) {
        $fn = '[other]';
    }

    return $class === '' ? $fn : $class.'::'.$fn;
}

$ready = [$constructorReady, $methodReady, $graphReady, $validationReady, $validationResultsReady];
if (! $cached || ! $graphs || $resolution || $smoke || $expected !== 1025
    || $ready !== array_fill(0, 5, $mode === 'stock' ? true : null)
    || ! in_array($mode, ['native', 'stock'], true)
    || ($mode === 'native' && class_exists(Application::class, false))) {
    throw new RuntimeException('Wrong worker or pass state');
}
$before = runtimeProof();
$profiler = new ExcimerProfiler;
$profiler->setEventType(EXCIMER_CPU);
$profiler->setPeriod(0.005);
$profiler->start();
try {
    $during = runtimeProof();
    $samples = [];
    for ($i = 0; $i < $requests; $i++) {
        $samples[] = $cycle();
    }
} finally {
    $profiler->stop();
}
$after = runtimeProof();
$log = $profiler->flush();
$stacks = [];
$leaves = [];
$inclusive = [];
$events = 0;
$entries = 0;
foreach ($log as $entry) {
    $n = $entry->getEventCount();
    $frames = array_map('symbol', $entry->getTrace());
    if (! $frames || $n < 1) {
        throw new RuntimeException('Invalid CPU sample');
    }
    $entries++;
    $events += $n;
    $key = implode(';', array_reverse($frames));
    $stacks[$key] = ($stacks[$key] ?? 0) + $n;
    $leaves[$frames[0]] = ($leaves[$frames[0]] ?? 0) + $n;
    foreach (array_unique($frames) as $frame) {
        $inclusive[$frame] = ($inclusive[$frame] ?? 0) + $n;
    }
}
if ($events !== $log->getEventCount() || $entries < 10
    || ($inclusive['Illuminate\Foundation\Http\Kernel::handle'] ?? 0) < 5) {
    throw new RuntimeException('Insufficient application stack coverage');
}
arsort($stacks);
arsort($leaves);
arsort($inclusive);
echo json_encode([
    'mode' => $mode, 'php' => PHP_VERSION, 'laravel' => InstalledVersions::getPrettyVersion('laravel/framework'),
    'excimer' => phpversion('excimer'), 'runtime' => [$before, $during, $after],
    'ready' => array_combine(['constructor', 'method', 'graph', 'validation_success', 'validation_results'], $ready),
    'correct_cycles' => $expected, 'response_hash' => hash_final($hash),
    'sampled_cycles' => $requests, 'event' => 'EXCIMER_CPU', 'period_ms' => 5,
    'entries' => $entries, 'events' => $events, 'stacks' => $stacks, 'leaves' => $leaves, 'inclusive' => $inclusive,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), "\n";
