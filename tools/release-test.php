<?php

declare(strict_types=1);

require __DIR__.'/release.php';

use function ElideRelease\changes;
use function ElideRelease\check;
use function ElideRelease\encode;
use function ElideRelease\nextVersion;
use function ElideRelease\prepare;
use function ElideRelease\valid;

function releaseAssert(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

function releaseFails(callable $action): void
{
    try {
        $action();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException('Invalid release input was accepted.');
}

$root = sys_get_temp_dir().'/elide-package-release-'.bin2hex(random_bytes(6));
mkdir($root.'/src/Compiler', 0700, true);
mkdir($root.'/.changeset');
try {
    $change = ['package' => '0x15f/elide', 'type' => 'patch', 'summary' => 'Fix a guarded call.'];
    releaseAssert(valid('0.1.0-alpha.2') && valid('1.0.0') && ! valid('01.0.0') && ! valid("1.0.0\n"), 'Strict version syntax');
    releaseAssert(nextVersion('1.2.3', [$change]) === '1.2.4', 'Patch increment');
    releaseAssert(nextVersion('1.2.3', [[...$change, 'type' => 'minor']]) === '1.3.0', 'Minor increment');
    releaseAssert(nextVersion('1.2.3', [[...$change, 'type' => 'major'], $change]) === '2.0.0', 'Highest bump wins');
    releaseAssert(nextVersion('0.1.0-alpha.2', [$change]) === '0.1.0-alpha.3', 'Alpha sequence');
    file_put_contents($root.'/src/Compiler/Compiler.php', "<?php final class Compiler { public const VERSION = '0.1.0-alpha.2'; public const FORMAT = 82; }\n");
    file_put_contents($root.'/CHANGELOG.md', "# Changelog\n\n## Unreleased\n\n### Added\n\n- Existing unreleased work.\n");
    file_put_contents($root.'/.changeset/b.json', encode($change));
    file_put_contents($root.'/.changeset/a.json', encode([...$change, 'type' => 'minor', 'summary' => 'Add another guarded call.']));
    releaseAssert(array_keys(changes($root)) === ['a.json', 'b.json'], 'Deterministic ordering');
    $a = prepare($root);
    releaseAssert($a['version'] === '0.1.0-alpha.2' && $a['bootstrap'], 'Bootstrap retains already-unreleased alpha.2');
    releaseAssert(check($root) === $a && changes($root) === [], 'Release record, changelog, consumed changesets agree');
    releaseAssert(str_contains(file_get_contents($root.'/src/Compiler/Compiler.php'), 'FORMAT = 82'), 'Artifact format preserved');
    releaseFails(fn () => prepare($root));
    file_put_contents($root.'/.changeset/c.json', encode($change));
    $b = prepare($root);
    releaseAssert($b['version'] === '0.1.0-alpha.3' && ! $b['bootstrap'], 'Subsequent prerelease advances');
    releaseAssert(check($root) === $b, 'Subsequent release agrees');
    file_put_contents($root.'/.changeset/d.json', encode($change));
    $c = prepare($root, '0.1.0');
    releaseAssert($c['version'] === '0.1.0' && check($root) === $c, 'Explicit stable promotion');
    file_put_contents($root.'/.changeset/bad.name.json', encode($change));
    releaseFails(fn () => changes($root));
    unlink($root.'/.changeset/bad.name.json');
    file_put_contents($root.'/.changeset/e.json', encode([...$change, 'package' => 'other/package']));
    releaseFails(fn () => changes($root));
    unlink($root.'/.changeset/e.json');
    file_put_contents($root.'/.changeset/e.json', encode([...$change, 'summary' => "bad\nsummary"]));
    releaseFails(fn () => changes($root));
    unlink($root.'/.changeset/e.json');
    foreach ([['bootstrap' => 'yes'], ['changesets' => ['bad.json' => [...$change, 'package' => 'other/package']]], ['changesets' => ['../bad.json' => $change]], ['changesets' => 'invalid']] as $tamper) {
        file_put_contents($root.'/.release/release.json', encode([...$c, ...$tamper]));
        releaseFails(fn () => check($root));
    }
    file_put_contents($root.'/.release/release.json', encode($c));
    file_put_contents($root.'/src/Compiler/Compiler.php', "<?php final class Compiler { public const VERSION = '9.9.9'; }\n");
    releaseFails(fn () => check($root));
    echo "PASS: package release bootstrap, deterministic aggregation, bump precedence, prerelease, promotion, consumption and tamper rejection.\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($root);
}
