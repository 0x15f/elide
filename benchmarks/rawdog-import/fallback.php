<?php

declare(strict_types=1);

use Elide\Rawdog;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\Grammars\Grammar;

use function Rawdog\rawdog as sql;

require __DIR__.'/../../vendor/autoload.php';
if (function_exists('Rawdog\rawdog')) {
    throw new RuntimeException('Use isolated dependencies without rawdog.');
}
if ($argv[1] === 'elide') {
    Rawdog::register();
} else {
    require $argv[2];
}
$helper = (new ReflectionFunction('Rawdog\rawdog'))->getFileName();
if ($helper !== realpath($argv[2])) {
    throw new RuntimeException('Unexpected helper.');
}
$grammar = new Grammar(new Connection(null));

function checked(int $count, Grammar $grammar): int
{
    $values = ['sum(total)', 'count(*)'];
    $checksum = 0;
    for ($i = 0; $i < $count; $i++) {
        $value = $values[$i & 1];
        $expression = sql($value);
        if ($expression->getValue($grammar) !== $value) {
            throw new RuntimeException('Expression value mismatch.');
        }
        $checksum += strlen($value);
    }

    return $checksum;
}

if (checked(4096, $grammar) !== 4096 * 9 || sql(...)('count(*)')->getValue($grammar) !== 'count(*)') {
    throw new RuntimeException('Warmup mismatch.');
}
$count = (int) $argv[3];
$start = hrtime(true);
$checksum = checked($count, $grammar);
$elapsed = hrtime(true) - $start;
$status = opcache_get_status(false);
echo json_encode([
    'arm' => $argv[1],
    'helper' => hash_file('sha256', $helper),
    'expression' => hash_file('sha256', (new ReflectionClass(Expression::class))->getFileName()),
    'worker' => hash_file('sha256', __FILE__),
    'php' => PHP_VERSION,
    'opcache' => $status['opcache_enabled'],
    'jit' => $status['jit']['on'] ?? false,
    'settings' => array_map(ini_get(...), ['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size']),
    'count' => $count,
    'checksum' => $checksum,
    'elapsed_ns' => $elapsed,
], JSON_THROW_ON_ERROR), "\n";
