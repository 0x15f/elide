<?php

namespace Bench;

use ReflectionClass;
use RuntimeException;

final class SwitchController
{
    public function __invoke(string $phase): array
    {
        if (! in_array($phase, ['warm', 'hold', 'read'], true)) {
            abort(404);
        }

        if ($phase === 'hold') {
            $this->waitForSwitch();
        }

        // Check in the worker, after the barrier and before the first autoload.
        $loaded = class_exists(LateMarker::class, false);
        $read = $phase !== 'warm';
        if (! app()->configurationIsCached()) {
            throw new RuntimeException('Expected a cached configuration.');
        }

        return [
            'root' => basename(base_path()),
            'config' => config('release.id'),
            'controller' => '@RELEASE@',
            'overlay' => (new ReflectionClass(self::class))->getFileName() === base_path('.elide/source/app/SwitchController.php'),
            'cold_before' => $loaded,
            'late' => $read ? LateMarker::id() : null,
            'late_overlay' => $read ? (new ReflectionClass(LateMarker::class))->getFileName() === base_path('.elide/source/app/LateMarker.php') : null,
        ];
    }

    private function waitForSwitch(): void
    {
        $generation = ProbeMiddleware::$generation;
        if ($generation === null || class_exists(LateMarker::class, false) || is_file('/tmp/resume')) {
            throw new RuntimeException('Expected a cold worker and a fresh barrier.');
        }
        if (file_put_contents('/tmp/ready.pending', $generation) !== strlen($generation)
            || ! rename('/tmp/ready.pending', '/tmp/ready')) {
            throw new RuntimeException('Could not signal worker readiness.');
        }

        $deadline = hrtime(true) + 30_000_000_000;
        while (hrtime(true) < $deadline) {
            clearstatcache(true, '/tmp/resume');
            if (is_file('/tmp/resume') && file_get_contents('/tmp/resume') === $generation) {
                return;
            }
            usleep(10_000);
        }

        throw new RuntimeException('Timed out waiting for the replacement worker.');
    }
}
