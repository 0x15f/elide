<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Composer\Autoload\ClassLoader;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\BuildStore;
use Elide\Support\Filesystem;

$loader = array_values(ClassLoader::getRegisteredLoaders())[0];
if (($argv[1] ?? null) === '--prepare') {
    [$root,$case] = array_slice($argv, 2);
    $plain = str_replace('conditional-', '', $case);
    $original = $loader->findFile('Illuminate\\Support\\Traits\\Dumpable');
    $bytes = file_get_contents($original);
    $log = '$GLOBALS["override_calls"][]=['.var_export($plain, true).',array_map(static fn($f)=>[$f["class"]??null,$f["function"],$f["line"]??null],debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))]; ';
    $method = match ($plain) {
        'isoFormat' => 'public function isoFormat(string $format,?string $originalFormat=null):string { '.$log.'return parent::isoFormat($format,$originalFormat); }',
        'getIsoUnits' => 'public static function getIsoUnits():array { '.$log.'return parent::getIsoUnits(); }',
        'getPaddedUnit' => 'public function getPaddedUnit($unit,$length=2,$padString="0",$padType=STR_PAD_LEFT):string { '.$log.'return parent::getPaddedUnit($unit,$length,$padString,$padType)."@".(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)[0]["line"]??0); }',
        '__get' => 'public function __get(string $name):mixed { '.$log.'return parent::__get($name); }',
        'get' => 'public function get(\\Carbon\\Unit|string $name):mixed { '.$log.'return parent::get($name); }',
        'rawFormat' => 'public function rawFormat(string $format):string { '.$log.'return parent::rawFormat($format); }',
        'getOffsetString' => 'public function getOffsetString(string $separator=":"):string { '.$log.'return parent::getOffsetString($separator); }',
        'floorZeroPad' => 'private static function floorZeroPad(int|float $value,int $length):string { '.$log.'return "unused-child-shadow"; }',
        'getTimestamp' => 'public function getTimestamp():int { '.$log.'return parent::getTimestamp(); }',
        'getOffset' => 'public function getOffset():int { '.$log.'return parent::getOffset(); }',
        'property' => 'protected $year=2024;',
        'hook' => 'public int $extraProbe {get {$GLOBALS["override_calls"][]="public-hook";return 1;}}',
        'constant' => 'public const SECONDS_PER_MINUTE=0;',
        'unsupported-class' => '',
        'baseline' => '',
        default => throw new RuntimeException('unknown case'),
    };
    $changed = substr_replace($bytes, $method."\n", strrpos($bytes, '}'), 0);
    if (str_starts_with($case, 'conditional-')) {
        $pos = strpos($bytes, 'trait Dumpable');
        $changed = substr($bytes, 0, $pos).'if (\\defined("ELIDE_DUMPABLE_VARIANT")) { '.substr($changed, $pos).' } else { '.substr($bytes, $pos).' }';
    }
    file_put_contents($root.'/Dumpable.php', $changed);
    $loader->addClassMap(['Illuminate\\Support\\Traits\\Dumpable' => $root.'/Dumpable.php']);
    if ($case === 'unsupported-class') {
        $bytes = file_get_contents($loader->findFile('Illuminate\\Support\\Carbon'));
        file_put_contents($root.'/SupportCarbon.php', $bytes."\n// unknown source derivative\n");
        $loader->addClassMap(['Illuminate\\Support\\Carbon' => $root.'/SupportCarbon.php']);
    }
    if (is_dir($root.'/.elide')) {
        BuildStore::clean($root, '.elide');
    }
    $manifest = (new Compiler)->run(new Configuration($root, passes: ['models']));
    echo json_encode(['overlay' => isset($manifest['framework_overlays']['Carbon\\Traits\\Date']), 'optional_fallback' => array_filter($manifest['diagnostics'], static fn ($entry) => $entry->pass === 'carbon-numeric-iso' && $entry->status === 'fallback' && $entry->symbol === 'Illuminate\\Support\\Carbon') !== []]);
    exit;
}
if (($argv[1] ?? null) === '--consume') {
    [$root,$case,$mode] = array_slice($argv, 2);
    $loader->addClassMap(['Illuminate\\Support\\Traits\\Dumpable' => $root.'/Dumpable.php']);
    if ($case === 'unsupported-class') {
        $loader->addClassMap(['Illuminate\\Support\\Carbon' => $root.'/SupportCarbon.php']);
    }
    if (str_starts_with($case, 'conditional-')) {
        define('ELIDE_DUMPABLE_VARIANT', true);
    }
    if ($mode === 'candidate') {
        require $root.'/.elide/autoload.php';
    }
    $GLOBALS['override_calls'] = [];
    $out = [];
    foreach (['Carbon\\Carbon', 'Carbon\\CarbonImmutable', 'Illuminate\\Support\\Carbon'] as $class) {
        $date = new $class('2024-01-02T03:04:05.123456Z');
        for ($i = 0; $i < 3; $i++) {
            try {
                $date->isoFormat('YYYY-MM-DD[T]HH:mm:ss.SSSSSS[Z]');
            } catch (Throwable$e) {
            }
        }
        if (str_ends_with($case, 'property')) {
            if ($class === 'Illuminate\\Support\\Carbon') {
                $p = new ReflectionProperty($class, 'year');
                $p->setValue($date, new stdClass);
                set_error_handler(static function () use ($date, $p) {
                    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $f) {
                        if (($f['function'] ?? null) === 'getPaddedUnit') {
                            $p->setValue($date, $f['line'] ?? 0);
                            break;
                        }
                    }

                    return true;
                });
            }
        }
        try {
            $value = ['value' => $date->isoFormat('YYYY-MM-DD[T]HH:mm:ss.SSSSSSZ')];
        } catch (Throwable$e) {
            $value = ['error' => $e::class, 'message' => $e->getMessage(), 'trace' => array_map(static fn ($f) => [$f['class'] ?? null, $f['function'], $f['line'] ?? null], $e->getTrace())];
        }
        if (str_ends_with($case, 'property') && $class === 'Illuminate\\Support\\Carbon') {
            restore_error_handler();
        }
        $m = new ReflectionMethod($class, 'isoFormat');
        $s = (new ReflectionMethod(Carbon\Carbon::class, 'isoFormat'))->getStaticVariables();
        $out['values'][$class] = $value;
        $out['policies'][$class] = $s['__elideCarbonPolicies'][$class] ?? null;
        $out['classes'] = $s['__elideCarbonClasses'] ?? [];
    }
    $out['effects'] = $GLOBALS['override_calls'];
    $out['jit'] = opcache_get_status(false)['jit']['on'] ?? false;
    echo json_encode($out, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    exit;
}
$root = sys_get_temp_dir().'/elide-laravel-date-protocol-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
try {
    $flags = [];
    foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $name) {
        $flags[] = '-d';
        $flags[] = $name.'='.ini_get($name);
    }
    $expectedJit = opcache_get_status(false)['jit']['on'] ?? false;
    $execute = static function (array $args) use ($flags, $expectedJit): array {
        $process = proc_open([PHP_BINARY, ...$flags, __FILE__, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0 || $stderr !== '') {
            throw new RuntimeException('Laravel date protocol child failed: '.$stderr.$stdout);
        }

        $data = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
        if ($args[0] === '--consume' && $data['jit'] !== $expectedJit) {
            throw new RuntimeException('Laravel date child did not inherit JIT state.');
        }

        return $data;
    };
    $cases = ['baseline', 'isoFormat', 'getIsoUnits', 'getPaddedUnit', '__get', 'get', 'rawFormat', 'getOffsetString', 'floorZeroPad', 'getTimestamp', 'getOffset', 'property', 'hook', 'constant', 'unsupported-class', 'conditional-isoFormat', 'conditional-getIsoUnits', 'conditional-getPaddedUnit', 'conditional-__get', 'conditional-get', 'conditional-rawFormat', 'conditional-getOffsetString', 'conditional-floorZeroPad', 'conditional-getTimestamp', 'conditional-getOffset', 'conditional-property', 'conditional-hook', 'conditional-constant'];
    $supported = null;
    foreach ($cases as $case) {
        $directory = $root.'/'.$case;
        mkdir($directory, 0700);
        mkdir($directory.'/app');
        $prepare = $execute(['--prepare', $directory, $case]);
        $a = $execute(['--consume', $directory, $case, 'native']);
        $b = $execute(['--consume', $directory, $case, 'candidate']);
        if ($a['values'] !== $b['values'] || $a['effects'] !== $b['effects']) {
            throw new RuntimeException('Laravel date override behavior mismatch: '.$case);
        }
        if ($case === 'baseline') {
            $supported = isset($b['classes']['Illuminate\\Support\\Carbon']);
            if ($prepare['overlay'] && ! $supported && ! $prepare['optional_fallback']) {
                throw new RuntimeException('Default Laravel date class is missing from compiled plans.');
            }
        }
        if ($supported) {
            $conditional = str_starts_with($case, 'conditional-');
            $allowed = isset($b['classes']['Illuminate\\Support\\Carbon']);
            $policy = $b['policies']['Illuminate\\Support\\Carbon'] ?? null;
            if (($case === 'baseline' && (! $allowed || $policy !== true)) || ($case !== 'baseline' && ($allowed !== $conditional || ($conditional ? $policy !== false : $policy !== null))) || ($b['policies']['Carbon\\Carbon'] ?? null) !== true) {
                throw new RuntimeException('Laravel date optional/runtime rejection did not preserve base plans: '.$case);
            }
        }
    }
    echo "PASS: Laravel child-trait numeric overrides, conditional loaded definitions, optional unsupported classes and retained base plans.\n";
} finally {
    Filesystem::remove($root);
}
