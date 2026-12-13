<?php

declare(strict_types=1);

(static function (): void {
    $jit = function_exists('opcache_get_status') ? (opcache_get_status(false)['jit'] ?? []) : [];
    if (empty($jit['on']) || ($jit['kind'] ?? null) !== 5) {
        throw new RuntimeException('Test child expected active tracing JIT.');
    }
})();
