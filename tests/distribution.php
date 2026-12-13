<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Support\Filesystem;

/** Exercise Composer's distribution archive and installed executable, without dev dependencies. */
function distributionRun(array $command, string $directory, array $environment): string
{
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start distribution check.');
    }
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Distribution command failed: '.$output.$error);
    }

    return $output;
}

function distributionForbidden(string $name): bool
{
    return preg_match('~(^|/)(vendor|tests|benchmarks|site|\.git|\.github|\.cache|build|\.elide[^/]*|\.env(?:\.[^/]*)?)(/|$)|(^|/)composer\.lock$~', $name) === 1;
}

function distributionArchive(string $composer, string $source, string $directory, string $filename, array $environment): ZipArchive
{
    distributionRun([$composer, 'archive', '--format=zip', '--dir='.$directory, '--file='.$filename, '--no-interaction'], $source, $environment);
    $zip = new ZipArchive;
    if ($zip->open($directory.'/'.$filename.'.zip') !== true) {
        throw new RuntimeException('Composer did not produce a readable archive.');
    }
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $name = $zip->getNameIndex($index);
        if (distributionForbidden($name)) {
            $zip->close();
            throw new RuntimeException('Distribution includes a development, generated or private configuration artifact.');
        }
    }

    return $zip;
}

$package = dirname(__DIR__);
$composer = $argv[1] ?? 'composer';
$root = sys_get_temp_dir().'/elide-distribution-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
mkdir($root.'/archives');
mkdir($root.'/application');
$stage = $package.'/.elide-staging-distribution-'.bin2hex(random_bytes(6));
Filesystem::write($stage.'/sentinel.php', '<?php // Synthetic generated-artifact sentinel.');
$environment = getenv();
foreach (['COMPOSER_VENDOR_DIR', 'COMPOSER_BIN_DIR', 'COMPOSER_ROOT_VERSION'] as $variable) {
    unset($environment[$variable]);
}
$environment = [...$environment, 'COMPOSER' => 'composer.json', 'COMPOSER_AUTH' => '{}',
    'COMPOSER_HOME' => $root.'/composer-home', 'COMPOSER_CACHE_DIR' => $root.'/composer-cache', 'COMPOSER_NO_INTERACTION' => '1'];
try {
    // Test the package rules on synthetic files before archiving the checkout.
    $fixture = $root.'/fixture';
    $rules = json_decode(file_get_contents($package.'/composer.json'), true, flags: JSON_THROW_ON_ERROR)['archive'];
    Filesystem::write($fixture.'/composer.json', json_encode([
        'name' => 'demo/archive-privacy', 'version' => '1.0.0', 'archive' => $rules,
    ], JSON_THROW_ON_ERROR));
    foreach (['.git', 'nested/.git', '.env', '.env.local', 'nested/.env', 'nested/.env.production.local'] as $file) {
        if (! distributionForbidden($file) || ! distributionForbidden($file.'/sentinel')) {
            throw new RuntimeException('Archive validation missed a private file or directory.');
        }
        Filesystem::write($fixture.'/'.$file, basename($file) === '.git' ? 'gitdir: ../synthetic' : 'synthetic private sentinel');
    }
    $public = ['README.md', 'docs/.git-guide', 'assets/.environment.css'];
    foreach ($public as $file) {
        Filesystem::write($fixture.'/'.$file, 'synthetic public sentinel');
    }
    $zip = distributionArchive($composer, $fixture, $root.'/archives', 'fixture', $environment);
    foreach ($public as $file) {
        if ($zip->getFromName($file) !== 'synthetic public sentinel') {
            throw new RuntimeException('Archive rules excluded an unrelated public file.');
        }
    }
    $zip->close();

    $archive = $root.'/archives/elide.zip';
    $zip = distributionArchive($composer, $package, $root.'/archives', 'elide', $environment);
    $metadata = json_decode($zip->getFromName('composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $zip->close();
    $definition = [
        'name' => $metadata['name'], 'version' => 'dev-main', 'type' => 'library',
        'require' => $metadata['require'], 'autoload' => $metadata['autoload'], 'bin' => $metadata['bin'],
        'dist' => ['type' => 'zip', 'url' => 'file://'.$archive],
    ];
    $application = $root.'/application';
    Filesystem::write($application.'/composer.json', json_encode([
        'name' => 'demo/distribution-consumer',
        'repositories' => [['type' => 'package', 'package' => $definition]],
        'require' => [$metadata['name'] => 'dev-main'],
        'autoload' => ['psr-4' => ['DistributionFixture\\' => 'app/']],
        'config' => ['allow-plugins' => false],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    distributionRun([$composer, 'install', '--no-dev', '--no-scripts', '--no-plugins', '--prefer-dist', '--no-interaction'], $application, $environment);
    $binary = $application.'/vendor/bin/elide';
    $version = distributionRun([PHP_BINARY, $binary, 'version'], $application, $environment);
    if (! str_starts_with($version, 'Elide ')) {
        throw new RuntimeException('Installed CLI did not report its version.');
    }
    distributionRun([PHP_BINARY, $binary, 'init'], $application, $environment);
    Filesystem::write($application.'/elide.php', "<?php return ['sources' => ['app'], 'passes' => []];\n");
    Filesystem::write($application.'/app/Greeting.php', '<?php namespace DistributionFixture; final class Greeting { public function message(): string { return \'installed\'; } }');
    distributionRun([PHP_BINARY, $binary, 'compile'], $application, $environment);
    distributionRun([PHP_BINARY, $binary, 'verify'], $application, $environment);
    Filesystem::write($application.'/run.php', <<<'PHP'
<?php
require __DIR__.'/vendor/autoload.php';
require __DIR__.'/.elide/autoload.php';
if (function_exists('Rawdog\rawdog')) {
    throw new RuntimeException('The optional helper was registered automatically.');
}
\Elide\Rawdog::register();
$helper = new ReflectionFunction('Rawdog\rawdog');
if ($helper->getFileName() !== realpath(__DIR__.'/vendor/0x15f/elide/src/Runtime/rawdog.php')) {
    throw new RuntimeException('The optional helper was not loaded from the installed package.');
}
$class = new ReflectionClass(\DistributionFixture\Greeting::class);
$compiler = new ReflectionClass(\Elide\Compiler\Compiler::class);
if (!str_starts_with($class->getFileName(), __DIR__.'/.elide/source/')
    || $compiler->getFileName() !== realpath(__DIR__.'/vendor/0x15f/elide/src/Compiler/Compiler.php')) {
    throw new RuntimeException('Smoke check bypassed installed package or generated source.');
}
echo (new \DistributionFixture\Greeting)->message();
PHP);
    if (distributionRun([PHP_BINARY, $application.'/run.php'], $application, $environment) !== 'installed') {
        throw new RuntimeException('Installed package failed generated-source activation.');
    }
    $source = $root.'/linked-source';
    $zip = new ZipArchive;
    $zip->open($archive);
    $zip->extractTo($source);
    $zip->close();
    $consumer = json_decode(file_get_contents($application.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $consumer['repositories'] = [['type' => 'path', 'url' => $source, 'options' => ['symlink' => true, 'versions' => [$metadata['name'] => 'dev-main']]]];
    Filesystem::write($application.'/composer.json', json_encode($consumer, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    unlink($application.'/composer.lock');
    Filesystem::remove($application.'/vendor');
    Filesystem::remove($application.'/.elide');
    distributionRun([$composer, 'install', '--no-dev', '--no-scripts', '--no-plugins', '--prefer-dist', '--no-interaction'], $application, $environment);
    distributionRun([PHP_BINARY, $binary, 'version'], $application, $environment);
    distributionRun([PHP_BINARY, $binary, 'compile'], $application, $environment);
    if (! is_link($application.'/vendor/0x15f/elide') || distributionRun([PHP_BINARY, $application.'/run.php'], $application, $environment) !== 'installed') {
        throw new RuntimeException('Symlinked path package failed installed CLI or generated-source activation.');
    }
    echo "PASS: Composer archive exclusions, production-only dist/path installs, installed CLI and source-overlay activation.\n";
} finally {
    Filesystem::remove($stage);
    Filesystem::remove($root);
}
