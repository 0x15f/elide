<?php

namespace Bench;

use Composer\InstalledVersions;
use Illuminate\Database\Query\Expression;
use ReflectionClass;

final class HealthController
{
    public function __invoke(): array
    {
        $extension = extension_loaded('openswoole') ? 'openswoole' : 'swoole';
        $status = opcache_get_status(false);
        $jit = $status['jit'] ?? [];
        $file = (new ReflectionClass(FeedController::class))->getFileName();

        // All three controllers share one source file. Check actual ownership in the worker.
        $source = file_get_contents($file);
        $compiled = str_starts_with($file, base_path('.elide/source/'))
            && substr_count($source, 'new \\'.Expression::class.'(') === 3
            && ! str_contains($source, '::raw(');

        return [
            'php' => PHP_VERSION,
            $extension => phpversion($extension),
            'octane' => InstalledVersions::getPrettyVersion('laravel/octane'),
            'rawdog_installed' => InstalledVersions::isInstalled('0x15f/rawdog'),
            'rawdog_function' => function_exists('Rawdog\\rawdog'),
            'elide_installed' => InstalledVersions::isInstalled('0x15f/elide'),
            'app_class' => app()::class,
            'pid' => getmypid(),
            'opcache' => $status['opcache_enabled'] ?? false,
            'jit' => ($jit['enabled'] ?? false) && ($jit['on'] ?? false),
            'jit_kind' => $jit['kind'] ?? null,
            'jit_buffer_size' => $jit['buffer_size'] ?? 0,
            'raw_compiled' => $compiled,
            'workload_sha256' => hash('sha256', $source),
            'rawdog_calls' => substr_count($source, '\\Rawdog\\rawdog('),
        ];
    }
}
