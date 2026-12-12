<?php

declare(strict_types=1);

require __DIR__.'/compatibility-ci.php';

$revision = str_repeat('a', 40);
$pairs = [(object) ['php' => '8.5', 'laravel' => '12'], (object) ['php' => '8.5', 'laravel' => '13'], (object) ['php' => '8.6', 'laravel' => '13']];
$legacy = ['headSha' => $revision, 'conclusion' => 'success', 'jobs' => array_map(static fn (object $pair): array => ['name' => "PHP $pair->php / Laravel $pair->laravel", 'conclusion' => 'success'], $pairs)];
$rest = $legacy;
unset($rest['headSha']);
$rest += ['head_sha' => $revision, 'status' => 'completed', 'path' => '.github/workflows/tests.yml', 'event' => 'push', 'repository' => ['full_name' => '0x15f/elide'], 'head_repository' => ['full_name' => '0x15f/elide']];
$checks = 0;
$check = static function (bool $condition) use (&$checks): void {
    if (! $condition) {
        throw new RuntimeException('Compatibility CI provenance regression');
    }
    $checks++;
};
$check(compatibilityCiErrors($legacy, $revision, $pairs) === []);
$check(compatibilityCiErrors($rest, $revision, $pairs) === []);
foreach (['head_sha' => str_repeat('b', 40), 'conclusion' => 'failure', 'status' => 'in_progress', 'path' => '.github/workflows/other.yml', 'event' => 'pull_request'] as $field => $value) {
    $changed = $rest;
    $changed[$field] = $value;
    $check(compatibilityCiErrors($changed, $revision, $pairs) !== []);
}
foreach (['repository', 'head_repository'] as $field) {
    $changed = $rest;
    $changed[$field]['full_name'] = 'public-fixture/other';
    $check(compatibilityCiErrors($changed, $revision, $pairs) !== []);
}
$changed = $rest;
array_pop($changed['jobs']);
$check(compatibilityCiErrors($changed, $revision, $pairs) !== []);
$changed = $rest;
$changed['jobs'][] = $changed['jobs'][0];
$check(compatibilityCiErrors($changed, $revision, $pairs) !== []);
$check(compatibilityCiErrors(['status' => 'bounded_passed', 'source_commit' => $revision], $revision, $pairs) !== []);
$installed = ['kind' => 'installed-candidate-extensions', 'status' => 'bounded_passed', 'source_commit' => $revision, 'run_id' => 123, 'pairs' => []];
foreach ($pairs as $pair) {
    $version = $pair->laravel === '12' ? '12.77.0' : '13.46.0';
    $installed['pairs'][] = ['php' => $pair->php, 'framework_version' => $version,
        'ci' => ['head_sha' => $revision, 'job_conclusion' => 'success', 'run_id' => 123, 'job_name' => "Installed archive / PHP $pair->php / Laravel $version"],
        'extensions' => ['cached-boot' => ['status' => 'passed']]];
}
$check(compatibilityInstalledCiErrors($installed, $revision, $pairs) === []);
$changed = $installed;
$changed['source_commit'] = str_repeat('b', 40);
$check(compatibilityInstalledCiErrors($changed, $revision, $pairs) !== []);
$changed = $installed;
array_pop($changed['pairs']);
$check(compatibilityInstalledCiErrors($changed, $revision, $pairs) !== []);
$changed = $installed;
$changed['pairs'][] = $changed['pairs'][0];
$check(compatibilityInstalledCiErrors($changed, $revision, $pairs) !== []);
foreach (['head_sha' => str_repeat('b', 40), 'job_conclusion' => 'failure', 'job_name' => 'Different workflow job', 'run_id' => 999] as $field => $value) {
    $changed = $installed;
    $changed['pairs'][0]['ci'][$field] = $value;
    $check(compatibilityInstalledCiErrors($changed, $revision, $pairs) !== []);
}
$changed = $installed;
$changed['pairs'][0]['extensions']['cached-boot']['status'] = 'failed';
$check(compatibilityInstalledCiErrors($changed, $revision, $pairs) !== []);
$cachedProof = (object) ['id' => 'cached', 'kind' => 'installed-application', 'status' => 'passed', 'revision' => $revision];
$check(compatibilityFeatureProof('cached-boot-providers', $cachedProof, $revision, ['cached' => true]));
$check(! compatibilityFeatureProof('container', $cachedProof, $revision, ['cached' => true]));
$check(! compatibilityFeatureProof('unreviewed-feature', $cachedProof, $revision, ['cached' => true]));
$check(! compatibilityFeatureProof('cached-boot-providers', $cachedProof, $revision, []));
echo "PASS $checks compatibility CI provenance checks\n";
