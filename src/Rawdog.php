<?php

declare(strict_types=1);

namespace Elide;

/** Optional compatibility for existing imports outside generated code. */
final class Rawdog
{
    public static function register(): void
    {
        if (! \function_exists('Rawdog\\rawdog')) {
            require_once __DIR__.'/Runtime/rawdog.php';
        }
    }
}
