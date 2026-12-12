<?php

declare(strict_types=1);
use Composer\InstalledVersions;

// File preparation only. Compilation and serving are separate, untimed steps.
// Usage: php activate.php /owned/temporary/laravel-php [released-package] [parser-source]
$app = realpath($argv[1] ?? '') ?: throw new RuntimeException('App directory is required.');
$sdk = realpath($argv[2] ?? $app.'/vendor/0x15f/elide') ?: throw new RuntimeException('Released Elide package directory is required.');
$parser = realpath($argv[3] ?? $app.'/vendor/nikic/php-parser/lib/PhpParser') ?: throw new RuntimeException('PhpParser source directory is required.');
$pin = '820bd6cde24f4b7cd7d0956874f724309ea0cb3e';
if (! is_file($app.'/.elide-upstream-owned')
    || trim(file_get_contents($app.'/.elide-upstream-owned')) !== $pin) {
    throw new RuntimeException('Refusing to modify an app without the runner ownership/revision marker.');
}
require $app.'/vendor/autoload.php';
if (ltrim(InstalledVersions::getPrettyVersion('0x15f/elide') ?? '', 'v') !== '0.1.0-alpha.2'
    || InstalledVersions::getReference('0x15f/elide') !== '3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020'
    || realpath(InstalledVersions::getInstallPath('0x15f/elide') ?? '') !== $sdk) {
    throw new RuntimeException('Expected installed Packagist 0x15f/elide 0.1.0-alpha.2 at its pinned source reference.');
}
foreach (['src/Laravel/Bootstrap.php', 'src/Console/Application.php'] as $file) {
    if (! is_file($sdk.'/'.$file)) {
        throw new RuntimeException('Missing Elide/compiler dependency: '.$file);
    }
}
if (! is_file($parser.'/ParserFactory.php')) {
    throw new RuntimeException('PhpParser source directory is invalid.');
}
$bootstrap = $app.'/bootstrap/app.php';
$original = file_get_contents($bootstrap);
if (substr_count($original, 'return Application::configure(') !== 1
    || file_exists($app.'/elide-upstream-bridge.php') || file_exists($app.'/elide.php')) {
    throw new RuntimeException('Expected a fresh copy of the pinned upstream app.');
}
$bridge = <<<'PHP'
<?php

// Keep the upstream application's own Laravel/Octane dependency graph authoritative.
$loader = require __DIR__.'/vendor/autoload.php';
$loader->addPsr4('Elide\\', __SDK__.'/src', true);
$loader->addPsr4('PhpParser\\', __PARSER__, true);

PHP;
$bridge = str_replace(['__SDK__', '__PARSER__'], [var_export($sdk, true), var_export($parser, true)], $bridge);
file_put_contents($app.'/elide-upstream-bridge.php', $bridge);
$selection = <<<'PHP'
require_once __DIR__.'/../elide-upstream-bridge.php';
$elideBenchmarkMode = getenv('ELIDE_UPSTREAM_MODE') ?: 'native';
if (! in_array($elideBenchmarkMode, ['native', 'elide'], true)) {
    throw new RuntimeException('ELIDE_UPSTREAM_MODE must be native or elide.');
}
$elideBenchmarkApplication = $elideBenchmarkMode === 'elide'
    ? \Elide\Laravel\Bootstrap::application(dirname(__DIR__))
    : Application::class;

return $elideBenchmarkApplication::configure(
PHP;
file_put_contents($bootstrap, str_replace('return Application::configure(', $selection, $original));
file_put_contents($app.'/elide.php', <<<'PHP'
<?php

return [
    'sources' => ['app'],
    'output' => '.elide',
    'passes' => ['container', 'methods', 'controllers', 'routes', 'pipelines', 'events', 'jobs', 'validators', 'resolution', 'graphs', 'eloquent', 'models', 'serializers', 'helpers', 'facades', 'config'],
    'intrinsics' => ['framework.stock-helpers', 'graphs.stages', 'graphs.pure', 'graphs.instances', 'http.middleware'],
];

PHP);
file_put_contents($app.'/elide-upstream-compile.php', <<<'PHP'
<?php

require __DIR__.'/elide-upstream-bridge.php';
exit((new \Elide\Console\Application)->run($argv));

PHP);
echo json_encode([
    'upstream_commit' => $pin,
    'app' => $app,
    'sdk' => $sdk,
    'elide_release' => InstalledVersions::getPrettyVersion('0x15f/elide'),
    'elide_reference' => InstalledVersions::getReference('0x15f/elide'),
    'bootstrap_original_sha256' => hash('sha256', $original),
    'bootstrap_integrated_sha256' => hash_file('sha256', $bootstrap),
    'mode_variable' => 'ELIDE_UPSTREAM_MODE',
    'compile_command' => [PHP_BINARY, $app.'/elide-upstream-compile.php', 'compile', '--project='.$app, '--boot', '--json'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
