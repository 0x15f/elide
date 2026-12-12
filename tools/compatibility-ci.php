<?php

declare(strict_types=1);

/** Accept immutable legacy summaries and complete GitHub REST run snapshots. */
function compatibilityCiErrors(array $ci, string $revision, array $pairs): array
{
    $errors = [];
    if (($ci['head_sha'] ?? $ci['headSha'] ?? null) !== $revision || ($ci['conclusion'] ?? null) !== 'success') {
        $errors[] = 'CI evidence does not prove successful exact revision';
    }
    if (isset($ci['head_sha']) && (($ci['status'] ?? null) !== 'completed'
        || ($ci['path'] ?? null) !== '.github/workflows/tests.yml'
        || ! in_array($ci['event'] ?? null, ['push', 'workflow_dispatch'], true)
        || ($ci['repository']['full_name'] ?? null) !== '0x15f/elide'
        || ($ci['head_repository']['full_name'] ?? null) !== '0x15f/elide')) {
        $errors[] = 'CI REST workflow/repository/event provenance mismatch';
    }
    foreach ($pairs as $pair) {
        $name = "PHP $pair->php / Laravel $pair->laravel";
        $jobs = array_values(array_filter($ci['jobs'] ?? [], static fn (array $job): bool => ($job['name'] ?? null) === $name));
        if (count($jobs) !== 1 || ($jobs[0]['conclusion'] ?? null) !== 'success') {
            $errors[] = "CI evidence lacks successful $name";
        }
    }

    return $errors;
}
