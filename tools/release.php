<?php

declare(strict_types=1);

namespace ElideRelease;

use RuntimeException;

function version(string $root): string
{
    if (! preg_match("/public const VERSION = '([^']+)';/", file_get_contents($root.'/src/Compiler/Compiler.php'), $m)) {
        throw new RuntimeException('Compiler version missing.');
    }

    return $m[1];
}

function valid(string $v): bool
{
    return preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-(alpha|beta|rc)\.([1-9][0-9]*))?$/D', $v) === 1;
}

function encode(array $v): string
{
    return json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
}

function validateChange(mixed $v): array
{
    if (! is_array($v) || array_diff(array_keys($v), ['package', 'type', 'summary']) !== []
        || ($v['package'] ?? null) !== '0x15f/elide' || ! in_array($v['type'] ?? null, ['patch', 'minor', 'major'], true)
        || ! is_string($v['summary'] ?? null) || trim($v['summary']) === '' || preg_match('/[\x00-\x1f]/', $v['summary'])) {
        throw new RuntimeException('Invalid changeset schema.');
    }

    return $v;
}

function changes(string $root): array
{
    $all = [];
    foreach (glob($root.'/.changeset/*.json') ?: [] as $path) {
        if (! preg_match('/^[a-zA-Z0-9_-]+\.json$/D', basename($path))) {
            throw new RuntimeException('Invalid changeset name.');
        }
        $all[basename($path)] = validateChange(json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
    }
    ksort($all, SORT_STRING);

    return $all;
}

function nextVersion(string $v, array $changes): string
{
    if (! valid($v) || $changes === []) {
        throw new RuntimeException('A valid current version and pending changesets are required.');
    }
    if (preg_match('/^(.*)-(alpha|beta|rc)\.([0-9]+)$/D', $v, $m)) {
        return $m[1].'-'.$m[2].'.'.((int) $m[3] + 1);
    }
    [$major, $minor, $patch] = array_map('intval', explode('.', $v));
    $types = array_column($changes, 'type');

    return in_array('major', $types, true) ? ($major + 1).'.0.0'
        : (in_array('minor', $types, true) ? $major.'.'.($minor + 1).'.0' : $major.'.'.$minor.'.'.($patch + 1));
}

function notes(string $target, array $pending): string
{
    $text = '## '.$target."\n\n";
    foreach (['major', 'minor', 'patch'] as $type) {
        $items = array_filter($pending, static fn (array $v): bool => $v['type'] === $type);
        if ($items !== []) {
            $text .= '### '.ucfirst($type)."\n\n";
            foreach ($items as $v) {
                $text .= '- '.trim($v['summary'])."\n";
            }
            $text .= "\n";
        }
    }

    return trim($text);
}

function prepare(string $root, ?string $requested = null): array
{
    $pending = changes($root);
    $current = version($root);
    // Bootstrap: the source already names alpha.2, but no release record exists yet.
    $bootstrap = ! is_file($root.'/.release/release.json');
    $target = $requested ?? ($bootstrap ? $current : nextVersion($current, $pending));
    if ($pending === [] || ! valid($target) || ! version_compare($target, $current, $bootstrap ? '>=' : '>')) {
        throw new RuntimeException('Release must advance its version (bootstrap may retain it) and consume changesets.');
    }
    $path = $root.'/src/Compiler/Compiler.php';
    $source = str_replace("public const VERSION = '$current';", "public const VERSION = '$target';", file_get_contents($path), $count);
    $changelog = file_get_contents($root.'/CHANGELOG.md');
    if ($count !== 1 || ! str_contains($changelog, "## Unreleased\n") || str_contains($changelog, '## '.$target."\n")) {
        throw new RuntimeException('Expected version/Unreleased heading missing or release already recorded.');
    }
    $record = ['version' => $target, 'previous' => $current, 'bootstrap' => $bootstrap, 'changesets' => $pending, 'notes' => notes($target, $pending)];
    if (! is_dir($root.'/.release')) {
        mkdir($root.'/.release', 0755, true);
    }
    file_put_contents($path, $source);
    file_put_contents($root.'/CHANGELOG.md', str_replace("## Unreleased\n", "## Unreleased\n\n".$record['notes']."\n", $changelog));
    file_put_contents($root.'/.release/release.json', encode($record));
    foreach (array_keys($pending) as $name) {
        unlink($root.'/.changeset/'.$name);
    }

    return $record;
}

function check(string $root): array
{
    $v = json_decode(file_get_contents($root.'/.release/release.json'), true, 512, JSON_THROW_ON_ERROR);
    if (! is_array($v) || ! is_string($v['version'] ?? null) || ! is_string($v['previous'] ?? null)
        || ! is_bool($v['bootstrap'] ?? null) || ! is_array($v['changesets'] ?? null) || $v['changesets'] === []
        || ! is_string($v['notes'] ?? null)) {
        throw new RuntimeException('Invalid release record schema.');
    }
    foreach ($v['changesets'] as $name => $change) {
        if (! is_string($name) || ! preg_match('/^[a-zA-Z0-9_-]+\.json$/D', $name)) {
            throw new RuntimeException('Invalid release changeset name.');
        }
        validateChange($change);
    }
    if (! valid($v['version'] ?? '') || version($root) !== $v['version'] || ! valid($v['previous'] ?? '')
        || ! version_compare($v['version'], $v['previous'], ($v['bootstrap'] ?? false) ? '>=' : '>')
        || empty($v['changesets']) || notes($v['version'], $v['changesets']) !== ($v['notes'] ?? null)
        || ! str_contains(file_get_contents($root.'/CHANGELOG.md'), $v['notes'])) {
        throw new RuntimeException('Release record, compiler version and changelog do not agree.');
    }

    return $v;
}

function main(array $argv): void
{
    $root = dirname(__DIR__);
    $command = $argv[1] ?? '';
    if ($command === 'changeset') {
        $v = ['package' => '0x15f/elide', 'type' => $argv[2] ?? '', 'summary' => $argv[3] ?? ''];
        if (! in_array($v['type'], ['patch', 'minor', 'major'], true) || trim($v['summary']) === '' || preg_match('/[\x00-\x1f]/', $v['summary'])) {
            throw new RuntimeException('Usage: php tools/release.php changeset patch|minor|major "Summary"');
        }
        $name = bin2hex(random_bytes(6)).'.json';
        file_put_contents($root.'/.changeset/'.$name, encode($v));
        echo $name."\n";
    } elseif ($command === 'status') {
        $pending = changes($root);
        echo encode(['version' => version($root), 'pending' => count($pending), 'next' => $pending === [] ? null : (is_file($root.'/.release/release.json') ? nextVersion(version($root), $pending) : version($root))]);
    } elseif ($command === 'prepare') {
        if (isset($argv[2]) && ! str_starts_with($argv[2], '--version=')) {
            throw new RuntimeException('Usage: php tools/release.php prepare [--version=0.1.0-alpha.3]');
        }
        echo encode(prepare($root, isset($argv[2]) ? substr($argv[2], 10) : null));
    } elseif ($command === 'check') {
        echo encode(check($root));
    } else {
        throw new RuntimeException('Commands: changeset, status, prepare, check');
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        main($argv);
    } catch (\Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
