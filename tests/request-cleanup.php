<?php

declare(strict_types=1);

use Elide\Compiler\RequestCleanupCompiler;
use Elide\Runtime\FrameworkOverlay;
use Elide\Support\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;

require_once dirname(__DIR__).'/vendor/autoload.php';

if (($argv[1] ?? null) === 'worker') {
    [,,$arm,$mode,$root] = $argv;
    $GLOBALS['effects'] = [];
    $GLOBALS['scalarHits'] = $GLOBALS['regexHits'] = 0;
    if ($mode === 'preloaded') {
        class_exists(TrimStrings::class);
    }
    if ($arm !== 'native') {
        FrameworkOverlay::install(require $root.'/'.$arm.'/map.php', $root.'/'.$arm);
    }
    if ($mode === 'alternative') {
        eval('namespace Illuminate\\Foundation\\Http\\Middleware; class ConvertEmptyStringsToNull extends TransformsRequest { protected function transform($key,$value) { $GLOBALS["effects"][]=$key;return $value; } }');
    }
    $addHelper = static function (string $name): void {
        $scope = match ($name) {
            'is_array','is_string','strlen' => 'Illuminate\\Foundation\\Http\\Middleware',
            'preg_match','preg_quote','str_replace','is_iterable' => 'Illuminate\\Support',
        };
        eval('namespace '.$scope.';function '.$name.'(...$args) { $GLOBALS["effects"][]="'.$name.'";return \\'.$name.'(...$args); }');
    };
    if (str_starts_with($mode, 'early-')) {
        $addHelper(substr($mode, 6));
    }

    class CustomTrimCleaner extends TrimStrings
    {
        protected function transform($key, $value)
        {
            $GLOBALS['effects'][] = ['custom', $key];

            return parent::transform($key, $value);
        }
    }

    $trim = new TrimStrings;
    $nulls = new ConvertEmptyStringsToNull;
    $rows = [];
    $max = new ReflectionProperty(TransformsRequest::class, 'maxKeyBytes');
    $bytes = new ReflectionProperty(TransformsRequest::class, 'keyBytes');
    $next = static function ($request) {
        $GLOBALS['effects'][] = 'next';

        return $request;
    };
    $cycle = static function ($cleaner, Request $request, int $limit = 65536) use (&$rows, $next, $max, $bytes) {
        $max->setValue($cleaner, $limit);
        $error = null;
        try {
            $cleaner->handle($request, $next);
        } catch (Throwable $exception) {
            $error = [$exception::class, $exception->getMessage(), $exception->getLine(), array_column(array_slice($exception->getTrace(), 0, 3), 'function')];
        }
        $rows[] = [$request->query->all(), $request->request->all(), $request->isJson() ? $request->json()->all() : null, $bytes->getValue($cleaner), $error, preg_last_error(), $GLOBALS['effects']];
        $GLOBALS['effects'] = [];
    };
    $make = static fn (array $values) => Request::create('/', 'POST', $values);
    $cycle($nulls, $make(['x' => 1]));
    $cycle($trim, $make(['sub' => []]));
    if ($mode === 'between') {
        $addHelper('is_string');
    }
    $cycle($trim, $make(['current_password' => ' first ']));
    if ($mode === 'unprimed') {
        $addHelper('preg_match');
    }
    $cycle($trim, $make(['plain' => ' value ']));
    if (str_starts_with($mode, 'late-')) {
        $addHelper(substr($mode, 5));
    }
    $mixed = ['name' => " \xc2\xa0text\0 ", 'nested' => [['name' => '  ', 'count' => 0, 'flag' => false, 'nil' => null, 'object' => new stdClass]], 'empty' => ''];
    foreach ([$trim, $nulls, new CustomTrimCleaner] as $cleaner) {
        foreach ([0, 5, 19, 65536] as $limit) {
            $request = $make($mixed);
            $request->query->replace(['a' => ' ']);
            $cycle($cleaner, $request, $limit);
        }
        $shared = ' ';
        $cycle($cleaner, $make(['rows' => ['a' => &$shared, 'b' => &$shared]]));
        $cycle($cleaner, Request::create('/?q=query', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{"nested":[{"a":42,"b":""}]}'));
    }
    foreach (['current_password', 'password', 'password_confirmation', 'passwordx', "\xff", "x\0y"] as $key) {
        preg_match('/./u', "\xff");
        $cycle($trim, $make([$key => '  ']));
    }
    TrimStrings::except(['nested.*.name', 'name']);
    $cycle($trim, $make($mixed));
    TrimStrings::flushState();
    TrimStrings::skipWhen(static fn ($request) => true);
    $cycle($trim, $make($mixed));
    TrimStrings::flushState();
    $cycle($trim, $make($mixed));
    if ($mode !== 'alternative') {
        ConvertEmptyStringsToNull::skipWhen(static fn ($request) => true);
        $cycle($nulls, $make($mixed));
        ConvertEmptyStringsToNull::flushState();
        $cycle($nulls, $make($mixed));
    }
    $method = new ReflectionMethod(TransformsRequest::class, 'cleanArray');
    $skip = new ReflectionMethod(TrimStrings::class, 'shouldSkip');
    foreach ([$method, $skip] as $owner) {
        $fallback = $mode === 'preloaded' || ($owner === $method && $mode === 'early-strlen');
        if (str_starts_with($owner->getFileName(), $root.'/') !== ($arm !== 'native' && ! $fallback)) {
            throw new RuntimeException('Unexpected request cleanup owner.');
        }
    }
    if ($arm === 'debug') {
        $modes = $method->getStaticVariables()['__elideModes'] ?? [];
        if ($mode === 'normal' && (! $GLOBALS['scalarHits'] || ! $GLOBALS['regexHits'] || ($modes[TrimStrings::class] ?? null) !== 1 || ($modes[ConvertEmptyStringsToNull::class] ?? null) !== 2)) {
            throw new RuntimeException('Unexercised request cleanup.');
        }
        if ($mode === 'alternative' && ($modes[ConvertEmptyStringsToNull::class] ?? null) !== 0) {
            throw new RuntimeException('Substitute middleware optimized.');
        }
        if (in_array($mode, ['unprimed', 'early-preg_match', 'early-preg_quote', 'early-str_replace', 'early-is_iterable', 'preloaded'], true) && $GLOBALS['regexHits']) {
            throw new RuntimeException('Bypassed helper or preloaded source.');
        }
        if (in_array($mode, ['early-is_array', 'early-is_string', 'preloaded'], true) && $GLOBALS['scalarHits']) {
            throw new RuntimeException('Bypassed scalar helper or preloaded source.');
        }
    }
    echo hash('sha256', serialize([$rows, $method->getStartLine(), $method->getEndLine(), $skip->getStartLine(), $skip->getEndLine()]));
    exit;
}

$root = sys_get_temp_dir().'/elide-cleanup-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
try {
    $compiler = new RequestCleanupCompiler;
    if ($compiler->compile($root, false) !== ['files' => [], 'map' => []]) {
        throw new RuntimeException('Uncontracted request cleanup overlay.');
    }
    $overlay = $compiler->compile($root, true);
    if (count($overlay['files']) !== 2) {
        if (in_array(Application::VERSION, ['12.77.0', '13.46.0'], true)) {
            throw new RuntimeException('Reviewed cleanup source was not compiled.');
        }
        echo "SKIP: unreviewed request cleanup source.\n";

        return;
    }
    foreach (['direct', 'debug'] as $arm) {
        foreach ($overlay['files'] as $path => $file) {
            if ($arm === 'debug') {
                [$find,$counter] = $path === 'framework/TrimStrings.php' ? ['return $key ===', 'regexHits'] : ['$cleaned = $value ===', 'scalarHits'];
                $file = str_replace($find, '++$GLOBALS["'.$counter.'"]; '.$find, $file, $count);
                if ($count !== 1) {
                    throw new RuntimeException('Missing cleanup branch.');
                }
            }
            Filesystem::write($root.'/'.$arm.'/'.$path, $file);
        }
        Filesystem::write($root.'/'.$arm.'/map.php', '<?php return '.var_export($overlay['map'], true).';');
    }
    $command = [PHP_BINARY, '-d', 'opcache.file_update_protection=0'];
    foreach (['opcache.enable_cli', 'opcache.jit', 'opcache.jit_buffer_size'] as $key) {
        $command[] = '-d';
        $command[] = $key.'='.ini_get($key);
    }
    foreach (['normal', 'alternative', 'preloaded', 'between', 'unprimed', 'early-is_array', 'early-is_string', 'late-is_array', 'late-is_string', 'early-is_iterable', 'early-preg_match', 'early-preg_quote', 'early-str_replace', 'late-preg_match', 'early-strlen', 'late-strlen'] as $mode) {
        $outputs = [];
        foreach (['native', 'direct', 'debug'] as $arm) {
            $p = proc_open([...$command, __FILE__, 'worker', $arm, $mode, $root], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $outputs[$arm] = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($p) !== 0 || $err !== '' || ! $outputs[$arm]) {
                throw new RuntimeException("Cleanup worker failed $arm/$mode ".$outputs[$arm].$err);
            }
        }
        if (count(array_unique($outputs)) !== 1) {
            throw new RuntimeException('Cleanup mismatch for '.$mode.': '.json_encode($outputs));
        }
    }
    echo "PASS: middleware cleanup, reference writes, byte limits, PCRE state, skip hooks and live fallbacks.\n";
} finally {
    Filesystem::remove($root);
}
