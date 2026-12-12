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

/** Installed application evidence uses its own job/step identities. */
function compatibilityInstalledCiErrors(array $matrix, string $revision, array $pairs): array
{
    $errors = [];
    if (($matrix['kind'] ?? null) !== 'installed-candidate-extensions' || ($matrix['status'] ?? null) !== 'bounded_passed'
        || ($matrix['source_commit'] ?? null) !== $revision) {
        $errors[] = 'Installed evidence source/kind/status mismatch';
    }
    $actual = [];
    foreach ($matrix['pairs'] ?? [] as $row) {
        $actual[] = $row['php'].'/'.explode('.', $row['framework_version'])[0];
        $ci = $row['ci'] ?? [];
        if (($ci['head_sha'] ?? null) !== $revision || ($ci['job_conclusion'] ?? null) !== 'success'
            || ($ci['run_id'] ?? null) !== ($matrix['run_id'] ?? null)
            || ($ci['job_name'] ?? null) !== "Installed archive / PHP {$row['php']} / Laravel {$row['framework_version']}"
            || ($row['extensions']['cached-boot']['status'] ?? null) !== 'passed') {
            $errors[] = 'Installed cached boot job/provenance missing';
        }
    }
    $expected = array_map(static fn (object $pair): string => "$pair->php/$pair->laravel", $pairs);
    sort($actual);
    sort($expected);
    if ($actual !== $expected) {
        $errors[] = 'Installed evidence must cover exactly the supported three pairs';
    }

    return $errors;
}

function compatibilityFeatureProof(string $feature, object $provenance, string $sourceRevision, array $installedProofs): bool
{
    return $provenance->status === 'passed'
        && (($provenance->kind === 'repository-tests' && $provenance->revision === $sourceRevision)
            || ($feature === 'cached-boot-providers' && $provenance->kind === 'installed-application' && isset($installedProofs[$provenance->id])));
}
