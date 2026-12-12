<?php

declare(strict_types=1);

require_once __DIR__.'/compatibility-ci.php';

/** Dependency-free validation and reporting for the bounded compatibility map. */
function compatibilitySchema(mixed $value, array $schema, string $path, array &$errors): void
{
    $valid = match ($schema['type'] ?? null) {
        'object' => $value instanceof stdClass,
        'array' => is_array($value),
        'string' => is_string($value),
        'integer' => is_int($value),
        'boolean' => is_bool($value),
        default => false,
    };
    if (! $valid) {
        $errors[] = "$path: expected ".($schema['type'] ?? 'known schema type');

        return;
    }
    if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
        $errors[] = "$path: value is outside enum";
    }
    if (is_string($value)) {
        if (strlen($value) < ($schema['minLength'] ?? 0)) {
            $errors[] = "$path: string is empty";
        }
        if (isset($schema['pattern']) && preg_match('~'.$schema['pattern'].'~D', $value) !== 1) {
            $errors[] = "$path: string does not match pattern";
        }
    } elseif (is_int($value) && $value < ($schema['minimum'] ?? PHP_INT_MIN)) {
        $errors[] = "$path: value is below minimum";
    } elseif (is_array($value)) {
        if (count($value) < ($schema['minItems'] ?? 0)) {
            $errors[] = "$path: too few items";
        }
        if (($schema['uniqueItems'] ?? false) && count(array_unique(array_map('serialize', $value))) !== count($value)) {
            $errors[] = "$path: duplicate items";
        }
        foreach ($value as $index => $item) {
            compatibilitySchema($item, $schema['items'], "$path/$index", $errors);
        }
    } elseif ($value instanceof stdClass) {
        $properties = get_object_vars($value);
        foreach ($schema['required'] ?? [] as $name) {
            if (! array_key_exists($name, $properties)) {
                $errors[] = "$path/$name: required property missing";
            }
        }
        foreach ($properties as $name => $item) {
            if (isset($schema['properties'][$name])) {
                compatibilitySchema($item, $schema['properties'][$name], "$path/$name", $errors);
            } elseif (($schema['additionalProperties'] ?? true) === false) {
                $errors[] = "$path/$name: unknown property";
            }
        }
    }
}

function compatibilityFile(string $root, string $path): bool
{
    return ! str_starts_with($path, '/') && ! str_contains($path, '\\')
        && ! in_array('..', explode('/', $path), true) && is_file($root.'/'.$path);
}

function compatibilityHistoricalSource(string $root, string $revision): array
{
    static $cache = [];
    if (isset($cache[$revision])) {
        return $cache[$revision];
    }
    $process = proc_open(['python3', $root.'/tools/installed-integration/evidence_source.py', '--repo', $root, '--commit', $revision, '--metadata'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot inspect historical evidence source.');
    }
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Historical source validation requires full Git history: '.$error);
    }

    return $cache[$revision] = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
}

$root = dirname(__DIR__);
$argv = $_SERVER['argv'] ?? [];
$command = $argv[1] ?? 'validate';
if (! in_array($command, ['validate', 'report'], true) || count($argv) > 3
    || (isset($argv[2]) && $argv[2] !== '--json')) {
    fwrite(STDERR, "Usage: php tools/compatibility.php [validate|report] [--json]\n");
    exit(2);
}
try {
    $map = json_decode(file_get_contents($root.'/compatibility/map.json'), flags: JSON_THROW_ON_ERROR);
    $schema = json_decode(file_get_contents($root.'/compatibility/schema.json'), true, flags: JSON_THROW_ON_ERROR);
    $errors = [];
    compatibilitySchema($map, $schema, '#', $errors);
    if ($errors !== []) {
        throw new RuntimeException(implode("\n", $errors));
    }
    $composer = json_decode(file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $commands = $composer['scripts']['test'];
    $tests = array_values(array_filter($commands, static fn (string $value): bool => str_starts_with($value, '@php tests/')));
    $scripts = array_values(array_unique(array_map(static fn (string $value): string => explode(' ', $value)[1], $tests)));
    $distribution = $composer['scripts']['test:distribution'] ?? null;
    if (! is_string($distribution) || ! str_starts_with($distribution, '@php tests/')
        || $map->inventory->distribution_scripts !== [explode(' ', $distribution)[1]]) {
        $errors[] = 'Distribution inventory differs from the registered Composer distribution command.';
    }
    foreach (['composer_test_invocations' => count($commands), 'synthetic_test_invocations' => count($tests), 'unique_synthetic_scripts' => count($scripts)] as $key => $count) {
        if ($count !== $map->inventory->$key) {
            $errors[] = "Inventory $key is stale: expected $count.";
        }
    }
    $pairs = array_map(static fn (object $pair): string => $pair->php.'/'.$pair->laravel, $map->supported_pairs);
    sort($pairs);
    if ($pairs !== ['8.5/12', '8.5/13', '8.6/13']) {
        $errors[] = 'Supported pairs differ from the maintained CI policy.';
    }
    $recordedSource = compatibilityHistoricalSource($root, $map->source_revision);
    if (($recordedSource['compiler']['version'] ?? null) !== $map->release) {
        $errors[] = 'Historical map release differs from its recorded compiler version.';
    }
    $configuration = file_get_contents($root.'/src/Configuration.php');
    preg_match('/foreach \\(\\$passes as \\$pass\\) \\{\\s+if \\(! in_array\\(\\$pass, \\[(.*?)\\]/s', $configuration, $passMatch);
    preg_match_all("/'([a-z]+)'/", $passMatch[1] ?? '', $passNames);
    $allowedPasses = $passNames[1];
    if ($allowedPasses === []) {
        $errors[] = 'Cannot derive compiler pass inventory from Configuration.';
    }
    $provenance = [];
    $installedProofs = [];
    foreach ($map->provenance as $item) {
        if (isset($provenance[$item->id])) {
            $errors[] = "Duplicate provenance: $item->id.";
        }
        $provenance[$item->id] = $item;
        foreach ($item->evidence as $path) {
            if (! compatibilityFile($root, $path)) {
                $errors[] = "Missing or unsafe provenance evidence: $path.";
            }
        }
        if ($item->status === 'passed' && $item->kind === 'installed-application') {
            if (count($item->evidence) !== 1 || ! isset($item->sha256) || ! compatibilityFile($root, $item->evidence[0])) {
                $errors[] = "Installed provenance requires one exact hashed matrix: $item->id.";

                continue;
            }
            $path = $item->evidence[0];
            if (hash_file('sha256', $root.'/'.$path) !== $item->sha256) {
                $errors[] = "Installed provenance matrix digest changed: $item->id.";
            }
            $matrix = json_decode(file_get_contents($root.'/'.$path), true, flags: JSON_THROW_ON_ERROR);
            foreach (compatibilityInstalledCiErrors($matrix, $item->revision, $map->supported_pairs) as $error) {
                $errors[] = "$error: $path.";
            }
            if (compatibilityHistoricalSource($root, $item->revision)['files'] !== $recordedSource['files']) {
                $errors[] = "Installed feature evidence differs from the map production source: $item->id.";
            }
            $process = proc_open(['python3', $root.'/tools/installed-integration/validate_extensions.py', '--matrix', $root.'/'.$path],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
            if (! is_resource($process)) {
                throw new RuntimeException('Cannot validate installed feature evidence.');
            }
            stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0) {
                $errors[] = "Installed feature evidence validation failed: $item->id. $error";
            } else {
                $installedProofs[$item->id] = true;
            }
        }
        if ($item->status === 'passed' && $item->kind === 'repository-tests') {
            foreach ($item->evidence as $path) {
                if (! compatibilityFile($root, $path)) {
                    continue;
                }
                $ci = json_decode(file_get_contents($root.'/'.$path), true, flags: JSON_THROW_ON_ERROR);
                foreach (compatibilityCiErrors($ci, $item->revision, $map->supported_pairs) as $error) {
                    $errors[] = "$error: $path.";
                }
            }
        }
    }
    $ids = [];
    $covered = [];
    foreach ($map->features as $feature) {
        if (isset($ids[$feature->id])) {
            $errors[] = "Duplicate feature: $feature->id.";
        }
        $ids[$feature->id] = true;
        foreach ($feature->tests as $path) {
            $installedTest = $feature->id === 'cached-boot-providers' && in_array($path, [
                'tools/installed-integration/extensions/cached-boot/probe.php',
                'tools/installed-integration/extensions/cached-boot/compare.py',
                'tools/installed-integration/test_cached_boot.py',
            ], true);
            if (! compatibilityFile($root, $path) || (! $installedTest && ! in_array($path, [...$scripts, ...$map->inventory->distribution_scripts], true))) {
                $errors[] = "Missing or unregistered feature test: $path.";
            }
        }
        foreach ($feature->passes as $pass) {
            if (! in_array($pass, $allowedPasses, true)) {
                $errors[] = "Unknown feature compiler pass: $pass.";
            }
            $covered[$pass] = true;
        }
        foreach ($feature->provenance as $id) {
            if (! isset($provenance[$id])) {
                $errors[] = "Unknown provenance $id on $feature->id.";
            }
        }
        $exercised = array_filter($feature->coverage, static fn (string $status): bool => str_starts_with($status, 'exercised_'));
        if ($exercised !== []) {
            $proof = array_filter($feature->provenance, static fn (string $id): bool => isset($provenance[$id])
                && compatibilityFeatureProof($feature->id, $provenance[$id], $map->source_revision, $installedProofs));
            if ($proof === [] || $feature->tests === []) {
                $errors[] = "Exercised feature requires tests and passed exact-source repository/installed provenance: $feature->id.";
            }
        }
        if ($feature->upstream->status === 'passed') {
            $errors[] = "Upstream passed status is reserved until runner-result verification is implemented: $feature->id.";
        }
        foreach ($feature->upstream->evidence as $path) {
            if (! compatibilityFile($root, $path)) {
                $errors[] = "Missing upstream feature evidence: $path.";
            }
        }
    }
    foreach (array_diff($allowedPasses, array_keys($covered)) as $pass) {
        $errors[] = "Compiler pass missing from map: $pass.";
    }
    if ($map->upstream->status === 'passed') {
        $errors[] = 'Upstream passed status is reserved until runner-result verification is implemented.';
    }
    foreach ($map->upstream->evidence as $path) {
        if (! compatibilityFile($root, $path)) {
            $errors[] = "Missing upstream evidence: $path.";
        }
    }
    $upstreamEvidence = [];
    $upstreamById = [];
    foreach ($map->upstream_runs as $run) {
        if (! compatibilityFile($root, $run->evidence)) {
            $errors[] = "Missing upstream run evidence: $run->evidence.";

            continue;
        }
        $bytes = file_get_contents($root.'/'.$run->evidence);
        if (hash('sha256', $bytes) !== $run->sha256) {
            $errors[] = "Upstream evidence changed: $run->id.";
        }
        $result = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        if (isset($run->ci)) {
            $ci = $result['ci_provenance'] ?? [];
            foreach (get_object_vars($run->ci) as $name => $value) {
                if ($name === 'phpunit_version') {
                    $packages = array_values(array_filter($ci['dependency_versions'] ?? [], static fn (array $package): bool => $package['name'] === 'phpunit/phpunit'));
                    if (count($packages) !== 1 || $packages[0]['version'] !== $value) {
                        $errors[] = "CI PHPUnit version mismatch: $run->id.";
                    }
                } elseif (($ci[$name] ?? null) !== $value) {
                    $errors[] = "CI provenance $name mismatch: $run->id.";
                }
            }
            $native = array_values(array_filter($result['runs'] ?? [], static fn (array $suite): bool => $suite['mode'] === 'native'));
            $nativePassed = $native !== [] && array_all($native, static fn (array $suite): bool => $suite['exit_code'] === 0);
            $warnings = array_sum(array_column($native, 'phpunit_reported_warnings'));
            if ($run->native_processes_passed !== $nativePassed || $run->all_processes_passed !== ($result['all_processes_passed'] ?? null)
                || $run->reported_native_warnings !== $warnings || $run->php_runtime !== ($result['php'] ?? null)
                || $run->ci->head_sha !== ($result['elide_commit'] ?? null)
                || $run->ci->dependency_lock_sha256 !== ($result['dependency_lock_sha256'] ?? null)
                || ($result['regression_gate']['differential_passed'] ?? false) !== true
                || ($ci['job_conclusion'] ?? null) !== 'success' || ($ci['dependency_versions'] ?? []) === []) {
                $errors[] = "CI runtime, baseline or differential outcome mismatch: $run->id.";
            }
        }
        if (($result['schema_version'] ?? null) !== 1 || ($result['scope'] ?? null) !== $run->scope
            || ($result['upstream_commit'] ?? null) !== $run->upstream_revision
            || ! str_starts_with($result['php'] ?? '', $run->php.'.') || ($result['upstream_tracked_diff'] ?? null) !== []) {
            $errors[] = "Upstream source/runtime identity mismatch: $run->id.";
        }
        $historical = compatibilityHistoricalSource($root, $result['elide_commit']);
        $historicalFiles = array_filter($historical['files'], static fn (string $path): bool => str_starts_with($path, 'src/') && str_ends_with($path, '.php'), ARRAY_FILTER_USE_KEY);
        $sourceFiles = array_keys($historicalFiles);
        $declaredFiles = array_keys($result['elide_source_sha256'] ?? []);
        sort($sourceFiles);
        sort($declaredFiles);
        if ($sourceFiles !== $declaredFiles) {
            $errors[] = "Upstream evidence lacks the complete src PHP hash inventory: $run->id.";
        }
        foreach ($result['elide_source_sha256'] ?? [] as $path => $hash) {
            if (($historicalFiles[$path] ?? null) !== $hash) {
                $errors[] = "Upstream evidence differs from its recorded Elide source: $path.";
            }
        }
        $modes = [];
        foreach ($result['runs'] ?? [] as $suite) {
            $key = $suite['suite'].'/'.$suite['mode'];
            if (isset($modes[$key]) || ($suite['timed_out'] ?? true)) {
                $errors[] = "Duplicate or timed-out upstream run: $run->id/$key.";
            }
            $modes[$key] = $suite;
        }
        $counts = ['tests' => 0, 'errors' => 0, 'failures' => 0, 'skipped' => 0];
        $invocations = [];
        $loaded = [];
        $success = 0;
        $fallback = 0;
        $assertionDelta = 0;
        foreach ($modes as $key => $suite) {
            if ($suite['mode'] !== 'native') {
                continue;
            }
            $paired = $modes[$suite['suite'].'/elide'] ?? [];
            foreach ($paired['activation']['method_invocations'] ?? [] as $method => $count) {
                if (str_contains($method, '__elide_')) {
                    $invocations[$method] = ($invocations[$method] ?? 0) + $count;
                }
            }
            foreach ($paired['activation']['classes'] ?? [] as $class => $identity) {
                if ($identity['generated_definition_loaded'] ?? false) {
                    $loaded[$class] = true;
                }
            }
            $success += $paired['activation']['validation_builtin_success_path_count'] ?? 0;
            $fallback += $paired['activation']['validation_builtin_fallback_count'] ?? 0;
            $comparison = $paired['comparison_to_native'] ?? [];
            $assertionDelta += $comparison['assertion_count_delta_elide_minus_native'] ?? 0;
            if (($comparison['same_test_ids'] ?? false) !== true
                || ($comparison['new_failure_or_error_ids'] ?? null) !== []
                || ($comparison['same_outcomes_for_every_test_id'] ?? false) !== true
                || ($comparison['shared_failure_semantic_differences'] ?? null) !== []
                || ($comparison['complete_process_evidence'] ?? false) !== true
                || ($comparison['same_aggregate_counts_except_assertions'] ?? false) !== true
                || ($comparison['same_whole_class_skip_names_and_counts'] ?? false) !== true
                || ($suite['test_ids_sha256'] ?? null) !== ($paired['test_ids_sha256'] ?? null)
                || ($paired['activation']['artifact_activated'] ?? false) !== true) {
                $errors[] = "Upstream paired identity, parity or activation missing: $run->id/$key.";
            }
            foreach ($counts as $metric => $unused) {
                $counts[$metric] += $suite[$metric] ?? 0;
                if (($suite[$metric] ?? null) !== ($paired[$metric] ?? null)) {
                    $errors[] = "Upstream paired $metric mismatch: $run->id/$key.";
                }
            }
        }
        if ($counts !== ['tests' => $run->tests_per_mode, 'errors' => $run->shared_errors, 'failures' => $run->shared_failures, 'skipped' => $run->shared_skipped]
            || $assertionDelta !== $run->assertion_count_delta || ($result['instrumented'] ?? true) !== $run->instrumented
            || count($modes) % 2 !== 0 || $modes === []) {
            $errors[] = "Upstream declared totals do not match evidence: $run->id.";
        }
        ksort($invocations);
        $declaredInvocations = [];
        foreach ($run->generated_method_invocations as $invocation) {
            $declaredInvocations[$invocation->method] = $invocation->count;
        }
        $loaded = array_keys($loaded);
        sort($loaded);
        if ($invocations !== $declaredInvocations || $loaded !== $run->loaded_generated_classes
            || $success !== $run->validation_builtin_success || $fallback !== $run->validation_builtin_fallback) {
            $errors[] = "Upstream declared activation counters do not match evidence: $run->id.";
        }
        $upstreamEvidence[$run->evidence] = $result;
        if (isset($upstreamById[$run->id])) {
            $errors[] = "Duplicate upstream run ID: $run->id.";
        }
        $upstreamById[$run->id] = $result;
    }
    foreach ($map->features as $feature) {
        foreach ($feature->upstream->runtime_evidence as $execution) {
            $result = $upstreamById[$execution->run_id] ?? [];
            $suites = array_values(array_filter($result['runs'] ?? [], static fn (array $suite): bool => $suite['mode'] === 'elide' && $suite['suite'] === $execution->suite));
            if (count($suites) !== 1) {
                $errors[] = "Runtime feature suite missing: $feature->id/$execution->run_id.";

                continue;
            }
            $activation = $suites[0]['activation'] ?? [];
            foreach ($execution->generated_classes as $class) {
                if (($activation['classes'][$class]['generated_definition_loaded'] ?? false) !== true) {
                    $errors[] = "Runtime generated class not loaded: $feature->id/$class.";
                }
            }
            foreach ($execution->generated_methods as $method) {
                if (($activation['method_invocations'][$method] ?? 0) < 1) {
                    $errors[] = "Runtime generated method not invoked: $feature->id/$method.";
                }
            }
            if (in_array('generated_overlay_invoked', $execution->execution, true) && $execution->generated_methods === []) {
                $errors[] = "Runtime generated invocation requires named method evidence: $feature->id.";
            }
            if (in_array('generated_definition_loaded', $execution->execution, true) && $execution->generated_classes === []) {
                $errors[] = "Runtime generated definition requires named class evidence: $feature->id.";
            }
        }
        if ($feature->upstream->status === 'paired_no_new_failures') {
            if ($feature->upstream->evidence === []) {
                $errors[] = "Paired upstream claim lacks evidence: $feature->id.";
            }
            foreach ($feature->upstream->evidence as $path) {
                if (! isset($upstreamEvidence[$path])) {
                    $errors[] = "Paired upstream feature evidence is not verified: $feature->id.";

                    continue;
                }
                $suites = array_values(array_filter($upstreamEvidence[$path]['runs'], static fn (array $suite): bool => $suite['mode'] === 'elide' && $suite['suite'] === $feature->upstream->suite));
                if (count($suites) !== 1) {
                    $errors[] = "Upstream feature suite missing: $feature->id.";

                    continue;
                }
                $activation = $suites[0]['activation'] ?? [];
                foreach ($feature->upstream->generated_classes as $class) {
                    if (($activation['classes'][$class]['generated_definition_loaded'] ?? false) !== true) {
                        $errors[] = "Upstream feature generated class not loaded: $feature->id/$class.";
                    }
                }
                foreach ($feature->upstream->generated_methods as $method) {
                    if (($activation['method_invocations'][$method] ?? 0) < 1) {
                        $errors[] = "Upstream feature generated method not invoked: $feature->id/$method.";
                    }
                }
                if (in_array('generated_overlay_invoked', $feature->upstream->execution, true) && $feature->upstream->generated_methods === []) {
                    $errors[] = "Generated invocation claim requires named method evidence: $feature->id.";
                }
                if (in_array('generated_definition_loaded', $feature->upstream->execution, true) && $feature->upstream->generated_classes === []) {
                    $errors[] = "Generated definition claim requires named class evidence: $feature->id.";
                }
            }
        }
    }
    if ($map->upstream->status === 'paired_no_new_failures') {
        if ($map->upstream->evidence === []) {
            $errors[] = 'Paired upstream status requires verified evidence.';
        }
        foreach ($map->upstream->evidence as $path) {
            if (! isset($upstreamEvidence[$path])) {
                $errors[] = "Unverified global upstream evidence: $path.";
            }
        }
    }
    if ($errors !== []) {
        throw new RuntimeException(implode("\n", $errors));
    }
    if (($argv[2] ?? '') === '--json') {
        echo json_encode($command === 'report' ? $map : ['valid' => true, 'features' => count($map->features), 'passes' => count($covered), 'inventory' => $map->inventory], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    } elseif ($command === 'validate') {
        echo 'PASS historical compatibility source/evidence, current test inventory and '.count($covered)." compiler passes. Current support requires its separate proof gate.\n";
    } else {
        echo "# Elide compatibility map\n\n$map->scope\n\n";
        echo 'Runtime pairs: '.implode(', ', $pairs).".\n\n";
        echo "{$map->inventory->composer_test_invocations} Composer test invocations; {$map->inventory->synthetic_test_invocations} synthetic test invocations; {$map->inventory->unique_synthetic_scripts} unique synthetic scripts; distribution checked separately.\n\n";
        echo "| Feature | Repository coverage | Upstream | Tests | Contracts | Native boundary |\n| --- | --- | --- | --- | --- | --- |\n";
        foreach ($map->features as $feature) {
            $links = array_map(static fn (string $path): string => "[$path](../$path)", $feature->tests);
            echo '| '.$feature->title.' | '.implode(', ', $feature->coverage).' | '.$feature->upstream->status.'; '.implode(', ', $feature->upstream->execution).'; '.$feature->upstream->note.' | '.implode(', ', $links)
                .' | '.str_replace('|', '\\|', implode(', ', $feature->contracts)).' | '.str_replace('|', '\\|', $feature->boundary)." |\n";
        }
        echo "\nUpstream: {$map->upstream->status}. {$map->upstream->note}\n";
        echo "\n| Feature | Runtime evidence | Execution | Boundary |\n| --- | --- | --- | --- |\n";
        foreach ($map->features as $feature) {
            foreach ($feature->upstream->runtime_evidence as $execution) {
                echo '| '.$feature->title.' | '.$execution->run_id.' | '.implode(', ', $execution->execution).' | '.$execution->note." |\n";
            }
        }
        foreach ($map->upstream_runs as $run) {
            echo "\n- Laravel $run->laravel / PHP $run->php ($run->scope): $run->tests_per_mode cases per mode; $run->shared_errors shared errors, $run->shared_failures shared failures, $run->shared_skipped shared skips; assertion delta $run->assertion_count_delta. [$run->id](../$run->evidence).\n";
            if (isset($run->ci)) {
                echo '  Native processes: '.($run->native_processes_passed ? 'passed' : 'baseline nonzero exits retained').'; reported native warnings: '.$run->reported_native_warnings.'. Runtime: '.$run->php_runtime.'. [Exact CI job]('.$run->ci->job_url.").\n";
            }
        }
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
