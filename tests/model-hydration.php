<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\Filesystem;
use HydrationTest\Article;
use HydrationTest\Author;
use HydrationTest\Plain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;

require dirname(__DIR__).'/vendor/autoload.php';

if (isset($argv[1])) {
    $root = $argv[2];
    if ($argv[1] !== 'cold') {
        class_exists(Model::class);
    }
    require $root.'/'.match ($argv[1]) {
        'native' => 'app/Rows.php',
        'instrumented' => 'probe.php',
        default => '.elide/autoload.php',
    };
    class_exists(Article::class);
    $results = [];
    $events = [];
    $dispatcher = new Dispatcher;
    Model::setEventDispatcher($dispatcher);
    $dispatcher->listen('eloquent.*', static function ($name, $payload) use (&$events) {
        $model = $payload[0];
        $events[] = [$name, $model->exists, $model->getConnectionName(), $model->getRawOriginal()];
        if (str_contains($name, '.retrieved:')) {
            if ($model->getRawOriginal('id') === -1) {
                throw new LogicException('observer failure');
            }
            $model->setAttribute('observed', true);
        }
    });
    foreach ([Article::class, Author::class, Plain::class] as $class) {
        $prototype = new $class;
        $expected = in_array($argv[1], ['compiled', 'instrumented'], true) ? $class : Model::class;
        if ((new ReflectionMethod($prototype, 'newInstance'))->getDeclaringClass()->getName() !== $expected) {
            throw new RuntimeException('Wrong hydration method owner.');
        }
        $prototype->setConnection('source')->setTable('alternate')->mergeCasts(['count' => 'integer']);
        $one = $prototype->newFromBuilder((object) ['id' => 1, 'count' => '3'], 'alternate-db');
        $two = $prototype->newFromBuilder(['id' => 2, 'count' => '4']);
        if ($one === $two || $one === $prototype || $two->count !== 4 || ! $one->observed || $one->getRawOriginal('observed') !== null) {
            throw new RuntimeException('Fresh hydration, live casts or retrieved effects lost.');
        }
        $results[] = [(array) $one, (array) $two, $one->toArray(), $two->toJson(), $one->getDirty()];
        try {
            $prototype->newFromBuilder(['id' => -1]);
            throw new RuntimeException('Retrieved exception was suppressed.');
        } catch (LogicException $failure) {
            $results[] = $failure->getMessage();
        }
        $lazy = (new ReflectionClass($class))->newLazyGhost(static function ($model) {
            $model->setConnection('lazy-source')->setTable('lazy-rows')->mergeCasts(['count' => 'string']);
        });
        $lazyRow = $lazy->newFromBuilder(['id' => 8, 'count' => 42]);
        if ($lazyRow->count !== '42' || $lazyRow->getTable() !== 'lazy-rows' || $lazyRow->getConnectionName() !== 'lazy-source') {
            throw new RuntimeException('Lazy source initialization was skipped.');
        }
        $results[] = (array) $lazyRow;
        $results[] = (array) $prototype->newInstance();
        $results[] = (array) Model::unguarded(fn () => $prototype->newInstance(['count' => '2'], true));
        Model::clearBootedModels();
        $results[] = (array) $prototype->newFromBuilder(['id' => 3]);
        $metadata = new ReflectionProperty(Model::class, 'classAttributes');
        $warmed = $metadata->getValue();
        foreach ($warmed as $key => $value) {
            $changed = $warmed;
            unset($changed[$key]);
            $metadata->setValue(null, $changed);
            $results[] = (array) $prototype->newFromBuilder(['id' => 4]);
            if ($metadata->getValue() != $warmed) {
                throw new RuntimeException('Skipped metadata repopulation: '.$key);
            }
        }
        $metadata->setValue(null, array_replace($warmed, [$class.'@Illuminate\\Database\\Eloquent\\Attributes\\Hidden@columns' => ['id']]));
        $results[] = $prototype->newFromBuilder(['id' => 5])->toArray();
        $metadata->setValue(null, $warmed);

        $traits = new ReflectionProperty(Model::class, 'traitInitializers');
        $initialized = $traits->getValue();
        $changed = $initialized;
        $changed[$class][] = 'markInitialized';
        $traits->setValue(null, $changed);
        $results[] = (array) $prototype->newFromBuilder(['id' => 6]);
        $traits->setValue(null, $initialized);
    }
    eval('namespace Illuminate\\Database\\Eloquent; function count($value) { return \\count($value); }');
    $results[] = (array) (new Author)->newFromBuilder(['id' => 7]);
    if ($argv[1] === 'instrumented' && ($GLOBALS['hydrated'] ?? null) !== [Article::class => 4, Author::class => 4, Plain::class => 4]) {
        throw new RuntimeException('Wrong hydration branch counts: '.json_encode($GLOBALS['hydrated'] ?? []));
    }
    echo hash('sha256', serialize([$results, $events]));

    return;
}
$root = sys_get_temp_dir().'/elide-hydration-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
try {
    Filesystem::write($root.'/app/Rows.php', <<<'ROWS'
<?php
namespace HydrationTest;
use Illuminate\Database\Eloquent\Model;
final class Article extends Model {
    public $timestamps = false;
    protected $guarded = [];
    protected $dateFormat = 'Y-m-d H:i:s.u';
    protected $casts = ['metadata' => 'array', 'published_at' => 'datetime', 'expires_at' => 'immutable_datetime'];
    public function markInitialized() { $this->setHidden(['changed']); }
}
final class Author extends Model {
    public $timestamps = false;
    protected $guarded = [];
    public function markInitialized() { $this->setHidden(['changed']); }
}
final class Plain extends Model {
    public function markInitialized() { $this->setHidden(['changed']); }
}
class Open extends Model {}
final class Custom extends Model { public function fill(array $attributes) { return parent::fill($attributes); } }
final class Derived extends Open {}
final class NestedCast extends Model { protected $casts = ['key' => ['integer']]; }
#[\AllowDynamicProperties]
final class Annotated extends Model {}
trait Extra {}
final class WithTrait extends Model { use Extra; }
final class Scoped extends Model {
    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function current($query) { return $query; }
}
final class Hooked extends Model { public string $marker { get => 'computed'; } }
final class Uninitialized extends Model { public string $marker; }
ROWS);
    require $root.'/app/Rows.php';
    $stock = new Configuration($root, output: '.elide', passes: ['models'], intrinsics: ['framework.stock-helpers']);
    (new Compiler)->run($stock);
    $source = file_get_contents($root.'/.elide/source/app/Rows.php');
    if (! str_contains($source, 'newInstanceWithoutConstructor')) {
        if (InstalledVersions::getReference('laravel/framework') === '7129f8a374a0fa604800440050edb827a3d9113e') {
            throw new RuntimeException('Expected the reviewed model hydration protocol.');
        }
        echo "SKIP: unsupported model hydration protocol.\n";

        return;
    }
    if (substr_count($source, 'newInstanceWithoutConstructor') !== 3) {
        throw new RuntimeException('Invalid model eligibility.');
    }
    (new Compiler)->run(new Configuration($root, output: '.plain', passes: ['models']));
    if (str_contains(file_get_contents($root.'/.plain/source/app/Rows.php'), 'newInstanceWithoutConstructor')) {
        throw new RuntimeException('Hydration requires the stock helper contract.');
    }
    // Keep the actual activated artifact untouched. Count only in a separate diagnostic copy.
    $needle = '$model = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();';
    Filesystem::write($root.'/probe.php', str_replace($needle, '$GLOBALS["hydrated"][self::class] = ($GLOBALS["hydrated"][self::class] ?? 0) + 1; '.$needle, $source));
    $outputs = [];
    foreach (['native', 'compiled', 'cold', 'instrumented'] as $mode) {
        $command = [PHP_BINARY];
        foreach (['opcache.enable_cli', 'opcache.jit', 'opcache.jit_buffer_size'] as $setting) {
            $command[] = '-d';
            $command[] = $setting.'='.ini_get($setting);
        }
        $child = proc_open([...$command, '-d', 'opcache.file_update_protection=0', __FILE__, $mode, $root], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $outputs[$mode] = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($child) !== 0 || $error !== '' || strlen($outputs[$mode]) !== 64) {
            throw new RuntimeException($mode.' failed '.$error.$outputs[$mode]);
        }
    }
    if (count(array_unique($outputs)) !== 1) {
        throw new RuntimeException('Model hydration diverged: '.json_encode($outputs));
    }
    echo "OK: model hydration, event dispatch, cache mutation and cold fallback.\n";
} finally {
    Filesystem::remove($root);
}
