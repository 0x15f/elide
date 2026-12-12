<?php

declare(strict_types=1);

// Compare production dependency identities; development packages are not installed.
// Usage: php check-lock.php [original.lock] [augmented.lock]
$originalPath = $argv[1] ?? '/harness/upstream-composer.lock';
$augmentedPath = $argv[2] ?? '/app/composer.lock';
$read = static function (string $path): array {
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Cannot read lockfile: '.$path);
    }
    $lock = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($lock) || ! isset($lock['packages']) || ! is_array($lock['packages'])) {
        throw new RuntimeException('Lockfile has no production package list: '.$path);
    }
    $packages = [];
    foreach ($lock['packages'] as $package) {
        if (! is_array($package) || ! is_string($package['name'] ?? null)
            || ! is_string($package['version'] ?? null) || isset($packages[$package['name']])) {
            throw new RuntimeException('Invalid or duplicate package entry: '.$path);
        }
        $packages[$package['name']] = [
            'version' => $package['version'],
            'source_reference' => $package['source']['reference'] ?? null,
            'dist_reference' => $package['dist']['reference'] ?? null,
        ];
    }
    ksort($packages);

    return $packages;
};
$original = $read($originalPath);
$augmented = $read($augmentedPath);
foreach ($original as $name => $identity) {
    if (! isset($augmented[$name]) || $augmented[$name] !== $identity) {
        throw new RuntimeException('Original production package identity changed or disappeared: '.$name);
    }
}
$additions = array_diff_key($augmented, $original);
if (array_keys($additions) !== ['0x15f/elide']) {
    throw new RuntimeException('The sole allowed production package addition is 0x15f/elide.');
}
$elide = $additions['0x15f/elide'];
$reference = '3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020';
if (ltrim($elide['version'], 'v') !== '0.1.0-alpha.2'
    || $elide['source_reference'] !== $reference || $elide['dist_reference'] !== $reference) {
    throw new RuntimeException('The added Elide package does not match the pinned release.');
}
echo json_encode([
    'production_dependencies_unchanged' => true,
    'original_production_packages' => count($original),
    'augmented_production_packages' => count($augmented),
    'original_lock_sha256' => hash_file('sha256', $originalPath),
    'augmented_lock_sha256' => hash_file('sha256', $augmentedPath),
    'addition' => $additions,
    'original_package_identities' => $original,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
