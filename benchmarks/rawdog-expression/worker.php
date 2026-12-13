<?php

declare(strict_types=1);
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Grammars\Grammar;

$options = getopt('', ['root:', 'rawdog:', 'arm:', 'count:', 'functional', 'without-rawdog']);
$root = $options['root'];
$arm = $options['arm'];
$count = (int) ($options['count'] ?? 1000000);
$functional = isset($options['functional']);
require $root.'/vendor/autoload.php';
if (! isset($options['without-rawdog'])) {
    require $options['rawdog'];
}
if ($arm === 'elide') {
    require $root.'/.elide/autoload.php';
}
$class = match ($arm) {
    'elide' => 'ElideExpressionBenchmark\\ElideCase',
    'rawdog' => 'ElideExpressionBenchmark\\RawdogCase',
    'direct' => 'ElideExpressionBenchmark\\DirectCase',
    default => throw new RuntimeException('Unknown arm'),
};
$grammar = new Grammar(new Connection(null));
$loaded = (new ReflectionMethod($class, 'run'))->getFileName();
$expected = $root.($arm === 'elide' ? '/.elide/source/app/ElideCase.php' : '/app/'.($arm === 'direct' ? 'DirectCase' : 'RawdogCase').'.php');
if ($loaded !== $expected) {
    throw new RuntimeException('Expected application source did not activate.');
}
if (isset($options['without-rawdog']) && function_exists('Rawdog\\rawdog')) {
    throw new RuntimeException('Unexpected rawdog dependency.');
}
if ($class::run(4096, $grammar) !== 4096 * 9) {
    throw new RuntimeException('Warm checksum mismatch.');
}
$start = $functional ? 0 : hrtime(true);
$checksum = $class::run($count, $grammar);
$elapsed = $functional ? null : hrtime(true) - $start;
if ($checksum !== $count * 9) {
    throw new RuntimeException('Measured checksum mismatch.');
}
$status = opcache_get_status(false);
echo json_encode(['arm' => $arm, 'iterations' => $count, 'warm_iterations' => 4096, 'checksum' => $checksum, 'elapsed_ns' => $elapsed, 'checked_loop_ns_per_operation' => $functional ? null : $elapsed / $count, 'timing_executed' => ! $functional, 'loaded_kind' => $arm === 'elide' ? 'compiled_application_overlay' : 'original_application_source', 'loaded_source_sha256' => hash_file('sha256', $loaded), 'rawdog_loaded' => function_exists('Rawdog\\rawdog'), 'php' => PHP_VERSION, 'opcache_enabled' => $status['opcache_enabled'] ?? false, 'jit' => $status['jit'] ?? null, 'settings' => ['opcache.enable_cli' => ini_get('opcache.enable_cli'), 'opcache.file_update_protection' => ini_get('opcache.file_update_protection'), 'opcache.jit' => ini_get('opcache.jit'), 'opcache.jit_buffer_size' => ini_get('opcache.jit_buffer_size')]], JSON_THROW_ON_ERROR), "\n";
