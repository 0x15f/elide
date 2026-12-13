<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';
require_once __DIR__.'/support/php-child.php';

use Elide\Support\Filesystem;

$package = dirname(__DIR__);
$root = sys_get_temp_dir().'/elide-cli-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
mkdir($root.'/app');
$count = 0;
function run(array $arguments): array
{
    $pipes = [];
    $process = proc_open($arguments, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot launch child process.');
    }
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $out, $err];
}
function expect(bool $ok, string $message): void
{
    global $count;
    $count++;
    if (! $ok) {
        throw new RuntimeException($message);
    }
}
try {
    $cli = [PHP_BINARY, $package.'/bin/elide'];
    [$code] = run([...$cli, 'init', '--project='.$root]);
    expect($code === 0, 'CLI init');
    Filesystem::write($root.'/app/Greeting.php', <<<'PHP'
<?php
namespace Demo;
final class Greeting
{
    public static function message(): string
    {
        return \Illuminate\Support\Facades\DB::raw('count(*)')->getValue(new \Illuminate\Database\Query\Grammars\Grammar(new \Illuminate\Database\Connection(null)));
    }
}
PHP);
    // Synthetic application autoloader: no dependency on another local project.
    Filesystem::write($root.'/vendor/autoload.php', '<?php require_once '.var_export($package.'/vendor/autoload.php', true).'; spl_autoload_register(static function ($class) { if ($class === \'Demo\\Greeting\') { require __DIR__.\'/../app/Greeting.php\'; } });');
    Filesystem::write($root.'/elide.php', "<?php return ['sources' => ['app'], 'output' => '.elide', 'passes' => ['container', 'raw', 'facades'], 'intrinsics' => ['db.raw']];\n");
    [$code, $output, $error] = run([...$cli, 'analyze', '--project='.$root, '--json']);
    expect($code === 0, 'CLI analyze: '.$error);
    $analysis = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    expect(count(array_filter($analysis['diagnostics'], fn ($d) => $d['pass'] === 'raw' && $d['status'] === 'compiled')) === 1, 'Raw intrinsic planned');
    expect(! is_dir($root.'/.elide'), 'Analyze does not write output');
    [$code, , $error] = run([...$cli, 'compile', '--project='.$root]);
    expect($code === 0, 'CLI compile: '.$error);
    expect(file_get_contents($root.'/.elide/.gitignore') === "*\n", 'Application artifacts ignore their own contents by default');
    [$code, , $error] = run([...$cli, 'verify', '--project='.$root]);
    expect($code === 0, 'CLI verify: '.$error);
    Filesystem::write($root.'/activate.php', '<?php require '.var_export($package.'/vendor/autoload.php', true).'; require __DIR__.\'/.elide/autoload.php\'; echo Demo\\Greeting::message();');
    [$code, $output, $error] = run([PHP_BINARY, $root.'/activate.php']);
    expect($code === 0 && $output === 'count(*)', 'Fresh-process overlay activation: '.$error);
    [$code] = run([...$cli, 'compile', '--project='.$root]);
    expect($code === 1, 'Existing build fails without overwrite');
    [$code] = run([...$cli, 'clean', '--project='.$root]);
    expect($code === 0 && ! is_dir($root.'/.elide'), 'CLI clean');
    [$code] = run([...$cli, 'compile', '--project='.$root, '--strict']);
    expect($code === 2 && ! is_dir($root.'/.elide'), 'Strict compilation refuses dynamic cases without writing');
    Filesystem::write($root.'/.elide/unrelated', 'leave me');
    [$code] = run([...$cli, 'clean', '--project='.$root]);
    expect($code === 1 && is_file($root.'/.elide/unrelated'), 'Clean refuses unrelated directory');
    Filesystem::remove($root.'/.elide');
    Filesystem::write($root.'/app/includes.php', '<?php function includeFixture($path) { return require $path; }');
    [$code, $output, $error] = run([...$cli, 'compile', '--project='.$root, '--json']);
    expect($code === 0, 'Conservative include build: '.$error);
    $manifest = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    expect(count(array_filter($manifest['diagnostics'], fn ($d) => $d['pass'] === 'source-overlay' && $d['status'] === 'fallback')) === 1, 'Include limitation is explicit');
    expect(! is_dir($root.'/.elide/source'), 'Unsupported file identity does not silently rewrite other source files');
    [$code] = run([...$cli, 'clean', '--project='.$root]);
    expect($code === 0, 'Clean owned fallback build');
    $lock = fopen($root.'/.elide.lock', 'c');
    flock($lock, LOCK_EX);
    [$code, , $error] = run([...$cli, 'compile', '--project='.$root]);
    expect($code === 1 && str_contains($error, 'Another compiler process'), 'Concurrent build lock respected');
    expect(! is_dir($root.'/.elide') && glob($root.'/.elide-staging-*') === [], 'Failed build leaves no partial artifact');
    flock($lock, LOCK_UN);
    fclose($lock);
    unlink($root.'/app/includes.php');
    Filesystem::write($root.'/elide.php', "<?php return ['sources' => ['app'], 'bootstrap' => 'bootstrap.php'];\n");
    Filesystem::write($root.'/bootstrap.php', '<?php return new \\Elide\\Profiling\\Container;');
    Filesystem::write($root.'/runner.php', '<?php return static function ($app) { $app->make(\\stdClass::class); $app->make(\\stdClass::class); $app->call(static fn ($value) => 2, [\'value\' => \'synthetic-profile-secret\']); };');
    [$code, $output, $error] = run([...$cli, 'profile', '--project='.$root, '--boot', '--runner=runner.php']);
    expect($code === 0, 'CLI profile: '.$error);
    $profile = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    expect($profile['workload']['stdClass']['calls'] === 2, 'CLI profile captures workload separately');
    expect($profile['profile_format'] === 1 && $profile['calls']['boot'] === [] && $profile['calls']['workload']['closure:runner.php:1']['calls'] === 1, 'CLI callback attribution has separate boot/workload phases');
    expect($profile['duration_ns']['workload'] > 0 && ! str_contains($output, 'synthetic-profile-secret') && ! str_contains($output, $root), 'CLI profile records duration without argument values or absolute project paths');
    Filesystem::write($root.'/app/Greeting.php', <<<'PHP'
<?php
namespace Demo;
use function Rawdog\rawdog as sql;
final class Greeting
{
    public static function expressions(): array
    {
        return [sql('sum(price)'), \Rawdog\rawdog('count(*)'), sql(0), sql(2.5), self::consume(sql('avg(price)'))];
    }
    private static function consume($expression) { return $expression; }
    public static function unsupported($value): array
    {
        return [sql(...), sql(...[$value]), sql(value: $value), sql($value, []), sql(trim($value)), sql(), sql($value)];
    }
    public static function local($value) { return rawdog($value); }
}
PHP);
    Filesystem::write($root.'/elide.php', "<?php return ['passes' => ['raw'], 'intrinsics' => ['rawdog.inline']];");
    [$code, $output, $error] = run([...$cli, 'compile', '--project='.$root, '--json']);
    expect($code === 0, 'Build rawdog import overlay: '.$error);
    $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    $sites = array_count_values(array_column(array_filter($report['diagnostics'], fn ($d) => $d['pass'] === 'raw'), 'status'));
    expect(($sites['compiled'] ?? 0) === 5 && ($sites['fallback'] ?? 0) === 7, 'Imported and fully qualified calls only, including explicit fallback counts');
    Filesystem::write($root.'/run-raw.php', <<<'PHP'
<?php
require __DIR__.'/vendor/autoload.php';
require __DIR__.'/.elide/autoload.php';
if (function_exists('Rawdog\rawdog')) { exit(1); }
$grammar = new Illuminate\Database\Query\Grammars\Grammar(new Illuminate\Database\Connection(null));
$expressions = Demo\Greeting::expressions();
$values = array_map(fn (Illuminate\Database\Query\Expression $expression) => $expression->getValue($grammar), $expressions);
if ($values !== ['sum(price)', 'count(*)', 0, 2.5, 'avg(price)']) { exit(2); }
PHP);
    [$code, , $error] = run([PHP_BINARY, $root.'/run-raw.php']);
    expect($code === 0, 'Execute imported rawdog calls without the helper: '.$error);
    [$code] = run([...$cli, 'clean', '--project='.$root]);
    expect($code === 0, 'Clean import overlay');
    // The original 0.1.0 helper with only its PHPDoc token removed.
    $source = '';
    foreach (token_get_all(file_get_contents($package.'/src/Runtime/rawdog.php')) as $token) {
        if (! is_array($token) || $token[0] !== T_DOC_COMMENT) {
            $source .= is_array($token) ? $token[1] : $token;
        }
    }
    expect(hash('sha256', $source) === 'cbacb72fb0d382052072a320bc5cfb3d3a30ce209437ca1810acc2bec2608788', 'Keep the executable rawdog 0.1.0 source unchanged');
    // The application chooses when to register the bridge. No Composer autoload side effects.
    Filesystem::write($root.'/bridge.php', <<<'PHP'
<?php
require_once __DIR__.'/vendor/autoload.php';
$existing = function_exists('Rawdog\rawdog');
Elide\Rawdog::register();
Elide\Rawdog::register();
if (!$existing && !function_exists('Rawdog\rawdog')) { exit(10); }
PHP);
    Filesystem::write($root.'/dynamic.php', <<<'PHP'
<?php
use function Rawdog\rawdog as sql;
require_once __DIR__.'/vendor/autoload.php';
if (function_exists('Rawdog\rawdog')) { exit(1); }
require __DIR__.'/bridge.php';
if ($argv[1] === 'compiled') { require __DIR__.'/.elide/autoload.php'; }
$grammar = new Illuminate\Database\Query\Grammars\Grammar(new Illuminate\Database\Connection(null));
$values = array_map(fn ($e) => $e->getValue($grammar), Demo\Greeting::expressions());
if ($values !== ['sum(price)', 'count(*)', 0, 2.5, 'avg(price)']) { exit(2); }
$call = sql(...);
foreach (['count(*)', 4, 1.5, false, null, new stdClass] as $value) {
    foreach ([sql($value), sql(value: $value), sql(...[$value]), $call($value)] as $item) {
        if ($item::class !== Illuminate\Database\Query\Expression::class || $item->getValue($grammar) !== $value) { exit(3); }
    }
}
try { Demo\Greeting::unsupported('count(*)'); exit(4); }
catch (InvalidArgumentException $e) {
    if ($e->getMessage() !== 'rawdog() does not accept bindings; use a query builder binding method.') { exit(5); }
}
try { sql(); exit(6); } catch (ArgumentCountError $e) {}
PHP);
    [$code, $output, $error] = run([PHP_BINARY, '-d', 'auto_prepend_file='.$root.'/bridge.php', $package.'/bin/elide', 'compile', '--project='.$root, '--json']);
    expect($code === 0 && $error === '', 'Compile with registered bridge: '.$error);
    $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    expect($sites === array_count_values(array_column(array_filter($report['diagnostics'], fn ($d) => $d['pass'] === 'raw'), 'status')), 'Bridge retains identical literal and fallback counts');
    foreach (['native', 'compiled'] as $mode) {
        [$code, , $error] = run(testPhpChild($root.'/dynamic.php', $mode));
        expect($code === 0 && $error === '', 'Bridge survives '.$mode.' execution without a separate helper package: '.$error);
    }
    [$code] = run([...$cli, 'clean', '--project='.$root]);
    expect($code === 0, 'Clean bridge overlay');

    Filesystem::write($root.'/elide.php', "<?php return ['passes' => ['raw'], 'intrinsics' => ['db.raw']];");
    [$code, $output] = run([...$cli, 'analyze', '--project='.$root, '--json']);
    expect($code === 0 && ! array_filter(json_decode($output, true, flags: JSON_THROW_ON_ERROR)['diagnostics'], fn ($d) => $d['pass'] === 'raw'), 'db.raw alone never compiles rawdog');
    Filesystem::write($root.'/elide.php', "<?php return ['passes' => ['raw'], 'intrinsics' => ['rawdog.inline']];");
    Filesystem::write($root.'/custom.php', '<?php namespace Rawdog; function rawdog($value) { return "custom"; }');
    [$code, , $error] = run([PHP_BINARY, '-r', 'require $argv[1]; require $argv[2]; exit(\Rawdog\rawdog(0) === "custom" ? 0 : 1);', $root.'/custom.php', $root.'/bridge.php']);
    expect($code === 0 && $error === '', 'An already defined helper wins');
    [$code, $output] = run([PHP_BINARY, '-d', 'auto_prepend_file='.$root.'/custom.php', $package.'/bin/elide', 'analyze', '--project='.$root, '--json']);
    expect($code === 0, 'Custom function analysis runs');
    expect(count(array_filter(json_decode($output, true, flags: JSON_THROW_ON_ERROR)['diagnostics'], fn ($d) => $d['pass'] === 'raw' && $d['status'] === 'fallback')) === 12, 'Custom helper remains native');
    Filesystem::write($root.'/custom.php', '<?php namespace Rawdog; function func_num_args() { return 2; }');
    [$code, $output] = run([PHP_BINARY, '-d', 'auto_prepend_file='.$root.'/custom.php', $package.'/bin/elide', 'analyze', '--project='.$root, '--json']);
    expect($code === 0 && count(array_filter(json_decode($output, true, flags: JSON_THROW_ON_ERROR)['diagnostics'], fn ($d) => $d['pass'] === 'raw' && $d['status'] === 'fallback')) === 12, 'Shadowed argument-count helper remains native');
    echo "PASS: $count CLI checks.\n";
} finally {
    Filesystem::remove($root);
}
