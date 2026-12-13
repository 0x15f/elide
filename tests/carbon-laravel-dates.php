<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Carbon\CarbonImmutable;
use Carbon\Factory;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;

if (($argv[1] ?? null) === '--worker') {
    [$root, $mode] = array_slice($argv, 2);
    if ($mode === 'candidate') {
        require $root.'/.elide/autoload.php';
    }
    class LaravelDateProbe extends Model
    {
        protected $dateFormat = 'Y-m-d H:i:s.u';

        protected $casts = ['posted_at' => 'datetime', 'immutable_at' => 'immutable_datetime'];

        protected $guarded = [];
    }
    class CustomLaravelDate extends Carbon
    {
        public function isoFormat(string $format, ?string $originalFormat = null): string
        {
            $GLOBALS['custom_dates'][] = 'mutable';

            return 'custom|'.parent::isoFormat($format, $originalFormat);
        }
    }
    class CustomImmutableDate extends CarbonImmutable
    {
        public function isoFormat(string $format, ?string $originalFormat = null): string
        {
            $GLOBALS['custom_dates'][] = 'immutable';

            return 'custom|'.parent::isoFormat($format, $originalFormat);
        }
    }
    $out = [];
    $proof = [];
    $GLOBALS['custom_dates'] = [];
    foreach (['default', 'immutable', 'factory', 'custom-mutable', 'custom-immutable', 'restored'] as $case) {
        Date::useDefault();
        if ($case === 'immutable') {
            Date::useClass(CarbonImmutable::class);
        } elseif ($case === 'factory') {
            Date::useFactory(new Factory(['locale' => 'fr'], Carbon::class));
        } elseif ($case === 'custom-mutable') {
            Date::useClass(CustomLaravelDate::class);
        } elseif ($case === 'custom-immutable') {
            Date::useClass(CustomImmutableDate::class);
        }
        $model = new LaravelDateProbe;
        $model->setRawAttributes(['id' => 7, 'created_at' => '2024-01-02 03:04:05.123456', 'updated_at' => '2024-03-10 01:59:59.998877', 'posted_at' => '2023-12-31 23:59:59.000001', 'immutable_at' => '2025-07-08 09:10:11.121314']);
        $raw = $model->getAttributes();
        $out[$case]['types'] = [$model->created_at::class, $model->posted_at::class, $model->immutable_at::class];
        for ($index = 0; $index < 4; $index++) {
            $out[$case]['values'][] = [$model->toArray(), $model->toJson()];
        }
        $out[$case]['raw_unchanged'] = $raw === $model->getAttributes();
        $model->setRawAttributes(array_replace($raw, ['created_at' => '2030-06-12 17:18:19.777777']));
        $out[$case]['changed'] = $model->toArray();
    }
    Date::useDefault();
    foreach (['Carbon\\Carbon', 'Carbon\\CarbonImmutable', 'Illuminate\\Support\\Carbon'] as $class) {
        $method = new ReflectionMethod($class, 'isoFormat');
        $statics = $method->getStaticVariables();
        $proof[$class] = ['file' => $method->getFileName(), 'owner' => $method->getDeclaringClass()->getName(), 'allowed' => isset($statics['__elideCarbonClasses'][$class]), 'policy' => $statics['__elideCarbonPolicies'][$class] ?? null];
    }
    $out['custom_dates'] = $GLOBALS['custom_dates'];
    echo json_encode(['results' => $out, 'proof' => $proof, 'serializer_owner' => (new ReflectionMethod(LaravelDateProbe::class, 'serializeDate'))->getDeclaringClass()->getName(), 'jit' => opcache_get_status(false)['jit']['on'] ?? false], JSON_THROW_ON_ERROR);
    exit;
}

$root = sys_get_temp_dir().'/elide-laravel-dates-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
mkdir($root.'/app');
try {
    $manifest = (new Compiler)->run(new Configuration($root, passes: ['models']));
    $flags = [];
    foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $name) {
        $flags[] = '-d';
        $flags[] = $name.'='.ini_get($name);
    }
    $expectedJit = opcache_get_status(false)['jit']['on'] ?? false;
    $execute = static function (string $mode) use ($root, $flags, $expectedJit): array {
        $process = proc_open([PHP_BINARY, ...$flags, __FILE__, '--worker', $root, $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0 || $stderr !== '') {
            throw new RuntimeException('Eloquent date child failed: '.$stderr.$stdout);
        }
        $data = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
        if ($data['jit'] !== $expectedJit) {
            throw new RuntimeException('Eloquent date child JIT settings differ.');
        }

        return $data;
    };
    $native = $execute('native');
    $candidate = $execute('candidate');
    if ($native['results'] !== $candidate['results'] || $candidate['serializer_owner'] !== Model::class) {
        throw new RuntimeException('Native Eloquent timestamp/cast/factory behavior differs.');
    }
    if ($candidate['results']['default']['types'][0] !== Carbon::class || $candidate['results']['default']['types'][2] !== CarbonImmutable::class) {
        throw new RuntimeException('Eloquent default date classes were not exercised.');
    }
    $unsupported = array_filter($manifest['diagnostics'], static fn ($entry) => $entry->pass === 'carbon-numeric-iso' && $entry->status === 'fallback');
    if (isset($manifest['framework_overlays']['Carbon\\Traits\\Date']) && $unsupported === []) {
        if (($candidate['proof']['Illuminate\\Support\\Carbon']['policy'] ?? null) !== true || ! $candidate['proof']['Illuminate\\Support\\Carbon']['allowed']
            || $candidate['proof']['Illuminate\\Support\\Carbon']['file'] !== $root.'/.elide/framework/CarbonDate.php') {
            throw new RuntimeException('Default Eloquent Laravel date policy was not accepted in the owned artifact.');
        }
    }
    echo "PASS: native Eloquent timestamp and datetime/immutable casts, live DateFactory switches, custom-subclass fallback and owned Laravel date policy.\n";
} finally {
    Filesystem::remove($root);
}

require __DIR__.'/support/carbon-laravel-protocol.php';
