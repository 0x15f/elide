<?php

declare(strict_types=1);

/** CLI -d options are local to each interpreter, even when using PHP_BINARY. */
function testPhpChild(string ...$arguments): array
{
    $command = [PHP_BINARY];
    foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $setting) {
        if (($value = ini_get($setting)) !== false) {
            $command[] = '-d';
            $command[] = $setting.'='.$value;
        }
    }

    if (ini_get('opcache.enable_cli') && ini_get('opcache.jit') === 'tracing' && ini_get('opcache.jit_buffer_size')) {
        // Check the worker before any fixture runs, including workers that exit early.
        $command[] = '-d';
        $command[] = 'auto_prepend_file='.__DIR__.'/assert-tracing.php';
    }

    return [...$command, ...$arguments];
}
