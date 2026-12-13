<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\Filesystem;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Validator;

if (($argv[1] ?? '') === '--global-array') {
    eval(<<<'SOURCE'
function is_array($value): bool {
    if ($GLOBALS['probeEnabled'] ?? false) {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            if (in_array($frame['function'], ['parseData', '__elide_parseData', 'replacePlaceholders', '__elide_replacePlaceholders'], true)) {
                $hash = 'H'.(++$GLOBALS['probeCount']);
                $GLOBALS['probeHash']->setValue(null, $hash);
                $GLOBALS['probeEffects'][] = [$frame['function'], $hash];
                break;
            }
        }
    }
    return get_debug_type($value) === 'array';
}
SOURCE);
    [$root, $mode] = array_slice($argv, 2);
    if ($mode === 'candidate') {
        require $root.'/.elide/autoload.php';
    }
    $v = new Validator(new Translator(new ArrayLoader, 'en'), [], []);
    $GLOBALS['probeHash'] = new ReflectionProperty($v, 'placeholderHash');
    $GLOBALS['probeEnabled'] = true;
    $out = [];
    foreach (['input', 'replacement'] as $case) {
        $GLOBALS['probeHash']->setValue(null, 'OLD');
        $GLOBALS['probeCount'] = 0;
        $GLOBALS['probeEffects'] = [];
        if ($case === 'input') {
            $value = $v->parseData(['outer.key' => ['inner.key' => 1], 'last.key' => 2]);
        } else {
            $replace = Closure::bind(function ($data) {
                return $this->replacePlaceholders($data);
            }, $v, Validator::class);
            $value = $replace(['__dot__OLD' => ['__dot__H1' => 1], '__asterisk__H2' => 2]);
        }
        $out[$case] = ['value' => $value, 'effects' => $GLOBALS['probeEffects'], 'hash' => $GLOBALS['probeHash']->getValue()];
    }
    $GLOBALS['probeEnabled'] = false;
    echo json_encode($out, JSON_THROW_ON_ERROR);

    exit;
}

if (($argv[1] ?? '') === '--worker') {
    [$root, $mode] = array_slice($argv, 2);
    if ($mode === 'candidate') {
        require $root.'/.elide/autoload.php';
    }
    $t = new Translator(new ArrayLoader, 'en');
    $v = new Validator($t, [], []);
    $hash = new ReflectionProperty($v, 'placeholderHash');
    $hash->setValue(null, 'HASH');
    $replace = Closure::bind(function ($data) {
        return $this->replacePlaceholders($data);
    }, $v, Validator::class);
    $shared = ['a.b' => 1];
    $ref = ['first' => &$shared, 'second' => &$shared];
    $cases = [[], ['name' => 'Ada', 'email' => 'a@example.test', 'quantity' => 3], ['a.b' => 1, 'a*b' => 2, '__dot__HASH' => 3], ['0' => 0, 1 => 1, -2 => 2, '' => null], ['nested' => ['a.b' => ['x*y' => true]], '__asterisk__HASH' => new stdClass], $ref];
    $out = [];
    $GLOBALS['effects'] = [];
    $warnings = [];
    set_error_handler(static function ($s, $m) use (&$warnings) {
        $warnings[] = [$s, $m];

        return true;
    });
    foreach (['', 'HASH', '123', '*.*', "\0"] as $h) {
        $hash->setValue(null, $h);
        foreach ($cases as $data) {
            $parsed = $v->parseData($data);
            $out[] = [$parsed, $replace($parsed)];
        }
    }
    $hash->setValue(null, 'HASH');
    $r = $v->parseData($ref);
    $r['first']['a__dot__HASHb'] = 8;
    $out[] = [$r, $ref, $shared];
    foreach ([null, 7, new class
    {
        public function __toString()
        {
            $GLOBALS['effects'][] = 'hash';

            return 'HASH';
        }
    }] as $h) {
        $hash->setValue(null, $h);
        $out[] = [$v->parseData(['a.b' => ['x*y' => 1]]), $replace(['a__dot__HASH' => 1])];
    }
    $hash->setValue(null, 'HASH');
    class InputOverride extends Validator
    {
        public function parseData(array $data)
        {
            $GLOBALS['effects'][] = 'override';

            return parent::parseData($data);
        }
    }
    $sub = new InputOverride($t, [], []);
    $out[] = $sub->parseData(['a.b' => ['x*y' => 3]]);
    $beforeHelpers = ['values' => $out, 'effects' => $GLOBALS['effects'], 'warnings' => $warnings];
    $inputMethod = new ReflectionMethod($v, 'parseData');
    $inputProof = ['file' => $inputMethod->getFileName(), 'native_helpers' => $inputMethod->getStaticVariables()['__elide_inputHelpers'] ?? null];
    // Known namespace substitutes remain native, including mutation during recursion.
    eval('namespace Illuminate\\Validation; function str_replace($s,$r,$v){$GLOBALS["effects"][]=["replace",$v];(new \\ReflectionProperty(Validator::class,"placeholderHash"))->setValue(null,"NEW");return \\str_replace($s,$r,$v);} function is_array($v){$GLOBALS["effects"][]="array";return \\is_array($v);}');
    try {
        $out[] = $v->parseData(['a.b' => ['x*y' => 2], 'last.key' => 3]);
    } catch (Throwable $e) {
        $out[] = [get_class($e), $e->getMessage()];
    }try {
        $out[] = $replace(['a__dot__HASH' => ['nested__dot__NEW' => 4]]);
    } catch (Throwable $e) {
        $out[] = [get_class($e), $e->getMessage()];
    }
    restore_error_handler();
    echo json_encode(['input_proof' => $inputProof, 'pre' => $beforeHelpers, 'values' => $out, 'effects' => $GLOBALS['effects'], 'warnings' => $warnings, 'jit' => opcache_get_status(false)['jit']['on'] ?? false], JSON_THROW_ON_ERROR),"\n";

    exit;
}
$root = sys_get_temp_dir().'/elide-validation-input-'.bin2hex(random_bytes(6));
mkdir($root.'/app', 0700, true);
$root = realpath($root);
try {
    $manifest = (new Compiler)->run(new Configuration($root, passes: ['validators']));
    $flags = [];
    foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $name) {
        $flags[] = '-d';
        $flags[] = $name.'='.ini_get($name);
    }
    $records = [];
    foreach (['native', 'candidate'] as $mode) {
        $process = proc_open([PHP_BINARY, ...$flags, __FILE__, '--worker', $root, $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0 || $stderr !== '') {
            throw new RuntimeException($mode.': '.$stderr.$stdout);
        }
        $records[$mode] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
    }
    if ($records['native']['pre'] !== $records['candidate']['pre']) {
        throw new RuntimeException('Native input parsing or placeholder state differs.');
    }
    if ($records['native']['jit'] !== $records['candidate']['jit'] || $records['native']['jit'] !== (opcache_get_status(false)['jit']['on'] ?? false)) {
        throw new RuntimeException('Validation input JIT settings differ.');
    }
    $compiledInput = array_filter($manifest['diagnostics'], static fn ($entry) => $entry->pass === 'validation-input' && $entry->status === 'compiled');
    if ($compiledInput !== [] && ($records['candidate']['input_proof']['file'] !== $root.'/.elide/framework/Validator.php' || $records['candidate']['input_proof']['native_helpers'] !== true)) {
        throw new RuntimeException('Owned input overlay/native-helper policy did not execute.');
    }
    $last = array_slice($records['candidate']['values'], -2);
    foreach ($last as $value) {
        if (($value[0] ?? null) !== LogicException::class || ($value[1] ?? null) !== 'Framework overlays require stock helper namespaces.') {
            throw new RuntimeException('Existing late namespace-helper rejection contract differs.');
        }
    }
    $globalOutputs = [];
    foreach (['native', 'candidate'] as $mode) {
        $process = proc_open([PHP_BINARY, ...$flags, '-d', 'disable_functions=is_array', __FILE__, '--global-array', $root, $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0 || $stderr !== '') {
            throw new RuntimeException('Global array helper child failed: '.$stderr.$stdout);
        }
        $globalOutputs[$mode] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
    }
    if ($globalOutputs['native'] !== $globalOutputs['candidate']) {
        throw new RuntimeException('Live hash or caller effects of global array helper differ.');
    }
    echo "PASS: recursive input copies, live placeholder state, references, key collisions, subclass effects and namespace-helper contract.\n";
} finally {
    Filesystem::remove($root);
}
