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
echo "PASS $checks compatibility CI provenance checks\n";
