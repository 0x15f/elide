<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Carbon\Traits\Date;
use Carbon\Unit;
use Composer\Autoload\ClassLoader;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Runtime\Artifact;
use Elide\Support\BuildStore;
use Elide\Support\Filesystem;

// Each namespace-helper case needs fresh PHP callsite binding, so reuse this file as a child worker.
if (($argv[1] ?? null) === '--worker') {
    [$root, $mode, $scenario] = array_slice($argv, 2);
    $helper = explode(':', $scenario, 2)[1] ?? 'preg_match';
    $bodies = [
        'preg_match' => 'function preg_match($p,$s,&$m=null,$f=0,$o=0){$GLOBALS["effects"][]="preg_match";return \\preg_match($p,$s,$m,$f,$o);}',
        'mb_strlen' => 'function mb_strlen($s,$e=null){$GLOBALS["effects"][]="mb_strlen";return \\mb_strlen($s,$e);}',
        'mb_substr' => 'function mb_substr($s,$o,$l=null,$e=null){$GLOBALS["effects"][]="mb_substr";return \\mb_substr($s,$o,$l,$e);}',
        'array_key_last' => 'function array_key_last($a){$GLOBALS["effects"][]="array_key_last";return \\array_key_last($a);}',
        'array_pop' => 'function array_pop(&$a){$GLOBALS["effects"][]="array_pop";return \\array_pop($a);}',
        'abs' => 'function abs($v){$GLOBALS["effects"][]=array_map(static fn($f)=>[$f["function"],$f["line"]??null],array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS),static fn($f)=>$f["function"]==="getPaddedUnit"));return \\abs($v);}',
        'str_pad' => 'function str_pad($s,$l,$p=" ",$t=STR_PAD_RIGHT){$f=array_values(array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS),static fn($f)=>$f["function"]==="getPaddedUnit"));$GLOBALS["effects"][]=$f[0]["line"]??null;return \\str_pad($s,$l,$p,$t)."@".($f[0]["line"]??0);}',
        'is_numeric' => 'function is_numeric($v){$GLOBALS["effects"][]=array_map(static fn($f)=>[$f["function"],$f["line"]??null],array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS),static fn($f)=>$f["function"]==="getPaddedUnit"));return \\is_numeric($v);}',
        'floor' => 'function floor($v){$GLOBALS["effects"][]=array_map(static fn($f)=>[$f["function"],$f["line"]??null],array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS),static fn($f)=>$f["function"]==="getPaddedUnit"));return \\floor($v);}',
    ];
    $GLOBALS['effects'] = [];
    if (str_starts_with($scenario, 'before:')) {
        eval('namespace Carbon\\Traits; '.$bodies[$helper]);
    }
    if (in_array($scenario, ['unit-alternate', 'trait-preloaded'], true)) {
        $name = $scenario === 'unit-alternate' ? 'Carbon\\Unit' : 'Carbon\\Traits\\Date';
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $loader->addClassMap([$name => $root.'/'.($scenario === 'unit-alternate' ? 'Unit.php' : 'Date.php')]);
        }
        if ($scenario === 'trait-preloaded') {
            trait_exists('Carbon\\Traits\\Date');
        }
    }
    if ($mode === 'candidate') {
        require $root.'/.elide/autoload.php';
    }
    $results = [];
    foreach (['Carbon\\Carbon', 'Carbon\\CarbonImmutable'] as $class) {
        foreach (['2024-03-10T01:59:59.123456-05:00', '0000-01-01T00:00:00.000001Z', '+12345-06-12T17:04:05.006007Z', '-0001-12-31T23:59:59Z'] as $index => $raw) {
            $date = $class::parse($raw);
            foreach (['en', 'fr', 'ar'] as $locale) {
                $date = $date->locale($locale);
                $before = $date->rawFormat('X-m-d H:i:s.u P');
                $results[$class.$index.$locale] = [$date->toISOString(), $date->toISOString(true), $date->rawFormat('X-m-d H:i:s.u P') === $before];
            }
            $date = $date->setTimezone('Asia/Kathmandu')->addDays(3)->addMicroseconds(777);
            $results[$class.$index.'mutated'] = [$date->toISOString(), $date->toISOString(true), $date->isoFormat('YYYY/MM/DD'), $date->isoFormat('LLLL')];
        }
    }
    if (str_starts_with($scenario, 'after:')) {
        eval('namespace Carbon\\Traits; '.$bodies[$helper]);
    }
    foreach (['UTF-8', 'ASCII', 'UTF-16LE', 'UTF-8'] as $encoding) {
        mb_internal_encoding($encoding);
        $results['encoding-'.$encoding] = (new Carbon\Carbon('2024-01-02T03:04:05.123456Z'))->toISOString();
    }
    // Warm class policies must not bypass malformed per-instance state or change retained error frames.
    foreach (['Carbon\\Carbon', 'Carbon\\CarbonImmutable'] as $class) {
        foreach (['uninitialized', 'dynamic-error', 'dynamic-handler', 'huge-year'] as $case) {
            $date = (new ReflectionClass($class))->newInstanceWithoutConstructor();
            if ($case !== 'uninitialized') {
                (new ReflectionMethod($class === 'Carbon\\Carbon' ? 'DateTime' : 'DateTimeImmutable', '__construct'))->invoke($date, '2024-01-02T03:04:05.123456Z');
                if (str_starts_with($case, 'dynamic-')) {
                    @$date->year = new stdClass;
                } elseif ($case === 'huge-year') {
                    $date = $date->setDate(PHP_INT_SIZE >= 8 ? 500000000000 : 500000000, 1, 1);
                }
            }
            $warnings = [];
            set_error_handler(static function ($level, $message) use (&$warnings, $case, $date): bool {
                $frames = array_map(static fn ($frame) => [$frame['class'] ?? null, $frame['function'], $frame['line'] ?? null], debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));
                $warnings[] = [$level, $message, $frames];
                if ($case === 'dynamic-handler') {
                    foreach ($frames as $frame) {
                        if ($frame[1] === 'getPaddedUnit') {
                            $date->year = $frame[2];
                            break;
                        }
                    }
                }

                return true;
            });
            try {
                $value = ['value' => $date->isoFormat('YYYY-MM-DD[T]HH:mm:ss.SSSSSS[Z]')];
            } catch (Throwable $error) {
                $value = ['error' => $error::class, 'message' => $error->getMessage(), 'frames' => array_map(static fn ($frame) => [$frame['class'] ?? null, $frame['function'], $frame['line'] ?? null], $error->getTrace())];
            } finally {
                restore_error_handler();
            }
            $results[$class.$case] = [$value, $warnings];
        }
    }
    $proof = [];
    foreach (['Carbon\\Carbon', 'Carbon\\CarbonImmutable'] as $class) {
        $method = new ReflectionMethod($class, 'isoFormat');
        $proof[$class] = ['file' => $method->getFileName(), 'lines' => [$method->getStartLine(), $method->getEndLine()], 'statics' => $method->getStaticVariables()];
    }
    echo json_encode(['results' => $results, 'effects' => $GLOBALS['effects'], 'proof' => $proof, 'jit' => opcache_get_status(false)['jit']['on'] ?? false], JSON_THROW_ON_ERROR);
    exit;
}

$root = sys_get_temp_dir().'/elide-carbon-numeric-iso-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
mkdir($root.'/app');
try {
    $native = new ReflectionClass(Date::class);
    $unit = new ReflectionClass(Unit::class);
    copy($native->getFileName(), $root.'/Date.php');
    copy($unit->getFileName(), $root.'/Unit.php');
    $manifest = (new Compiler)->run(new Configuration($root, passes: ['models']));
    $compiled = isset($manifest['framework_overlays']['Carbon\\Traits\\Date']);
    $flags = [];
    foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $name) {
        $flags[] = '-d';
        $flags[] = $name.'='.ini_get($name);
    }
    $expectedJit = opcache_get_status(false)['jit']['on'] ?? false;
    $execute = static function (string $mode, string $scenario) use ($root, $flags, $expectedJit): array {
        $process = proc_open([PHP_BINARY, ...$flags, __FILE__, '--worker', $root, $mode, $scenario], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0 || $stderr !== '') {
            throw new RuntimeException('Carbon child failed: '.$mode.'/'.$scenario.': '.$stderr.$stdout);
        }

        $result = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
        if ($result['jit'] !== $expectedJit) {
            throw new RuntimeException('Carbon child did not inherit the JIT runtime.');
        }

        return $result;
    };
    $scenarios = ['none', 'unit-alternate', 'trait-preloaded'];
    foreach (['before', 'after'] as $when) {
        foreach (['preg_match', 'mb_strlen', 'mb_substr', 'array_key_last', 'array_pop', 'abs', 'str_pad', 'is_numeric', 'floor'] as $helper) {
            $scenarios[] = $when.':'.$helper;
        }
    }
    foreach ($scenarios as $scenario) {
        $original = $execute('native', $scenario);
        $candidate = $execute('candidate', $scenario);
        if ($original['results'] !== $candidate['results'] || $original['effects'] !== $candidate['effects'] || $original['jit'] !== $candidate['jit']) {
            throw new RuntimeException('Carbon native/compiled mismatch: '.$scenario);
        }
        if ($compiled && $scenario === 'none') {
            foreach (['Carbon\\Carbon', 'Carbon\\CarbonImmutable'] as $class) {
                $proof = $candidate['proof'][$class];
                if ($proof['file'] !== $root.'/.elide/framework/CarbonDate.php'
                    || $proof['lines'] !== $original['proof'][$class]['lines']
                    || ($proof['statics']['__elideCarbonPolicies'][$class] ?? null) !== true
                    || ($proof['statics']['__elideCarbonWarmed'] ?? null) !== true) {
                    throw new RuntimeException('Carbon owned overlay/positive policy proof is missing.');
                }
            }
        }
        if ($compiled && $scenario === 'unit-alternate' && ($candidate['proof']['Carbon\\Carbon']['statics']['__elideCarbonPolicies']['Carbon\\Carbon'] ?? null) !== false) {
            throw new RuntimeException('Carbon alternate Unit source did not decline.');
        }
        if ($scenario === 'trait-preloaded' && $candidate['proof']['Carbon\\Carbon']['file'] !== $root.'/Date.php') {
            throw new RuntimeException('Preloaded Carbon trait did not remain native.');
        }
    }
    if ($compiled) {
        $path = $root.'/.elide/framework/CarbonDate.php';
        file_put_contents($path, "\n// changed generated source\n", FILE_APPEND);
        try {
            Artifact::verify($root.'/.elide', autoloadFramework: false);
            throw new RuntimeException('Changed Carbon artifact was accepted.');
        } catch (RuntimeException $error) {
            if (! str_contains($error->getMessage(), 'Generated artifact changed:')) {
                throw $error;
            }
        }
    }
    echo 'PASS: Carbon numeric ISO '.($compiled ? 'owned artifact/positive policies' : 'unsupported-source native fallback').", live dates/locale/timezones, 18 helper cases, source identity, malformed state, JIT propagation and artifact integrity.\n";
} finally {
    if (is_dir($root.'/.elide')) {
        BuildStore::clean($root, '.elide');
    }
    Filesystem::remove($root);
}

require __DIR__.'/support/carbon-numeric-protocol.php';
