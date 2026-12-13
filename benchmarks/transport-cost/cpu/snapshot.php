<?php

declare(strict_types=1);

// Read both single-threaded PHP tasks at phase boundaries only. Do not retain
// /proc command lines, system paths or any request data.
function snapshot(int $pid): array
{
    $at = hrtime(true);
    $stat = file_get_contents("/proc/$pid/stat");
    $sched = file_get_contents("/proc/$pid/schedstat");
    if ($stat === false || $sched === false || ! str_starts_with($stat, "$pid (")
        || ! preg_match('/^(\d+)\s+(\d+)\s+(\d+)\s*$/D', $sched, $parts)) {
        throw new RuntimeException('Linux process counters unavailable');
    }
    // Field 3 follows the final ')' of comm. Fields 14,15,20,22 are
    // utime, stime, thread count and starttime, respectively.
    $fields = explode(' ', substr($stat, strrpos($stat, ')') + 2));
    if (count($fields) < 20 || $fields[17] !== '1' || in_array($fields[0], ['X', 'Z'], true)) {
        throw new RuntimeException('Expected a live, single-threaded process');
    }

    return [
        'pid' => $pid,
        'started_ticks' => (int) $fields[19],
        'user_ticks' => (int) $fields[11],
        'system_ticks' => (int) $fields[12],
        'cpu_ns' => (int) $parts[1],
        'wait_ns' => (int) $parts[2],
        'slices' => (int) $parts[3],
        'from_ns' => $at,
        'to_ns' => hrtime(true),
    ];
}
