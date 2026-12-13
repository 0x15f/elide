<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\Filesystem;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Laravel\SerializableClosure\Support\ReflectionClosure;
use SerializationCase\Author;
use SerializationCase\Custom;
use SerializationCase\Post;
use SerializationCase\State;
use SerializationCase\Tag;

require dirname(__DIR__).'/vendor/autoload.php';

if (isset($argv[1])) {
    [$script,$mode,$root] = $argv;
    $late = str_starts_with($mode, 'late-');
    $mode = $late ? substr($mode, 5) : $mode;
    if ($mode === 'preload') {
        class_exists(Model::class);
    }
    if ($mode === 'native') {
        require $root.'/app/Rows.php';
    } else {
        require $root.'/.elide/autoload.php';
    }
    class_exists(Model::class);
    $castMethod = new ReflectionMethod(Model::class, 'addCastAttributesToArray');
    $onceMethod = new ReflectionMethod(Model::class, 'withoutRecursion');
    $compiled = $mode === 'compiled';
    foreach ([$castMethod, $onceMethod] as $method) {
        if (str_contains($method->getFileName(), '/.elide/framework/') !== $compiled) {
            throw new RuntimeException('Unexpected model trait owner.');
        }
    }
    if ($late) {
        $post = new Post;
        $post->toArray();
        $post->setRawAttributes(['count' => '2']);
        $post->getAttribute('count');
        $before = $post->toArray();
        $GLOBALS['lateCalls'] = 0;
        eval('namespace Illuminate\\Database\\Eloquent\\Concerns; function str_contains($a,$b){$GLOBALS["lateCalls"]++;return \\str_contains($a,$b);}');
        echo json_encode([$before, $post->toArray(), $GLOBALS['lateCalls']], JSON_THROW_ON_ERROR);

        return;
    }
    date_default_timezone_set('UTC');
    $cache = new ReflectionProperty(Model::class, 'castTypeCache');
    $registry = new ReflectionProperty(Model::class, 'primitiveCastTypes');
    $stack = new ReflectionProperty(Model::class, 'recursionCache');
    $casts = new ReflectionProperty(Model::class, 'casts');
    $defaults = $registry->getValue();
    $base = ['id' => '17', 'payload' => '{"rank":41}', 'count' => '42', 'published' => '2024-04-02 00:00:00.000001', 'expires' => '2025-02-09 01:03:04.900900'];
    $make = static fn () => (new Post)->setRawAttributes($base);
    $observations = [];
    $events = [];
    $run = static function (Model $row) use (&$observations, $cache, $stack, $castMethod) {
        try {
            $result = $row->toArray();
        } catch (Throwable $failure) {
            // Preserve the precise line and exception text while normalizing the
            // activated trait's physical path in PHP's caller-location suffix.
            $result = [$failure::class, str_replace('called in '.$castMethod->getFileName().' on line ', 'called in HasAttributes.php on line ', $failure->getMessage())];
        }
        $observations[] = [$result, $cache->getValue(), $row->getCasts()];
        if (count($stack->getValue()) !== 0) {
            throw new RuntimeException('Recursive call stack leaked.');
        }
    };

    $author = (new Author)->setRawAttributes(['id' => '3', 'name' => 'tag']);
    $post = $make()->setRelation('author', $author);
    $author->setRelation('post', $post);
    foreach (range(1, 5) as $iteration) {
        $run($post);
        $run($author);
    }
    $run($make()->setRelation('parent', $post)->setHidden(['id', 'expires']));
    $run($make()->setVisible(['id', 'count']));
    $aliased = $make();
    $aliased->setRawAttributes(['count' => &$aliased->casts['count']]);
    $run($aliased);
    if (($aliased->casts['count'] ?? null) !== 0) {
        throw new RuntimeException('Cast alias did not mutate through the raw attribute.');
    }
    $run($make()->setKeyType('string'));
    $run($make()->setIncrementing(false));
    $run($make()->setKeyName('count'));
    $run($make()->mergeCasts(['payload' => 'string', 'count' => 'bool']));
    $run($make()->setRawAttributes(['payload' => null, 'count' => null, 'id' => null]));
    $run($make()->setRawAttributes(['id' => true, 'payload' => '{}', 'count' => -0.75]));
    $run($make()->setRawAttributes(['id' => '1', 'count' => 2, 'payload' => '{"v":3}', 'published' => 'no date']));
    $run((new Custom)->setRawAttributes($base));
    $run($make()->mergeCasts(['count' => Tag::class]));
    $run($make()->mergeCasts(['count' => State::class]));
    $cache->setValue(null, []);
    $run($make());
    $cache->setValue(null, array_replace($cache->getValue(), ['integer' => 'string']));
    $run($make());
    $cache->setValue(null, []);
    $run($make());
    $registry->setValue(null, array_diff($defaults, ['integer']));
    $run($make());
    $registry->setValue(null, $defaults);
    $run($make());

    foreach (['current', 'next', 'key', 'cache', 'registry', 'arrayable', 'throw', 'recursive', 'late-map'] as $action) {
        $row = $make();
        $raw = $casts->getValue($row);
        $kind = 'integer';
        $referenced = $raw;
        $referenced['count'] = &$kind;
        if ($action === 'late-map') {
            $casts->setValue($row, $referenced);
        }
        Json::decodeUsing(static function ($json) use ($row, $action, $casts, $cache, $stack, $registry, $defaults, &$events, $raw, &$kind) {
            $frames = array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 9), 'function');
            $events[] = [$action, in_array('castAttribute', $frames, true), array_keys($stack->getValue()[$row] ?? [])];
            switch ($action) {
                case 'current': $row->mergeCasts(['payload' => Tag::class]);
                    break;
                case 'next': $row->mergeCasts(['count' => 'bool']);
                    break;
                case 'key': $row->setKeyName('payload')->setKeyType('string');
                    break;
                case 'cache': $cache->setValue(null, []);
                    break;
                case 'registry': $registry->setValue(null, array_diff($defaults, ['array']));
                    break;
                case 'arrayable': return new Collection(['test' => 4]);
                case 'throw': throw new LogicException('decoder failure');
                case 'recursive': Json::decodeUsing(null);
                    $events[] = $row->toArray();
                    break;
                case 'late-map': $kind = 'bool';
                    $casts->setValue($row, $raw);
                    break;
            }

            return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        });
        $run($row);
        Json::decodeUsing(null);
        $registry->setValue(null, $defaults);
        $run($make());
    }
    $row = $make();
    Date::useCallable(static function ($date) use ($row, &$events) {
        $events[] = ['date', $date::class];
        $row->mergeCasts(['expires' => 'string']);

        return $date;
    });
    $run($row);
    Date::useDefault();
    $run($make());

    if ($compiled) {
        $warm = $castMethod->getStaticVariables()['warmed'];
        $hashes = $onceMethod->getStaticVariables()['hashes'];
        foreach ([Post::class, Author::class] as $class) {
            if (empty($warm[$class]) || ! isset($hashes[$class])) {
                throw new RuntimeException('Model serialization warm state absent.');
            }
        }
        if (isset($warm[Custom::class]) || isset($hashes[Custom::class])) {
            throw new RuntimeException('Custom model received a plan.');
        }
    }
    eval('namespace Illuminate\\Database\\Eloquent\\Concerns; function in_array(...$args){return \\in_array(...$args);}');
    eval('namespace Illuminate\\Support; function hash(...$args){return \\hash(...$args);}');
    $run($make());
    echo json_encode([$observations, $events], JSON_THROW_ON_ERROR);

    return;
}

$root = sys_get_temp_dir().'/elide-model-serialize-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
try {
    Filesystem::write($root.'/app/Rows.php', <<<'ROWS'
<?php
namespace SerializationCase;
use Illuminate\Database\Eloquent\Model;
final class Post extends Model {
    public $timestamps=false;
    protected $dateFormat='Y-m-d H:i:s.u';
    public $casts=['payload'=>'array','count'=>'integer','published'=>'datetime','expires'=>'immutable_datetime'];
}
final class Author extends Model { public $timestamps=false; }
final class Custom extends Model {
    public function getCasts() { return ['count'=>'string']; }
}
enum State: int { case Ready=42; }
final class Tag implements \Illuminate\Contracts\Database\Eloquent\CastsAttributes, \Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes {
    public function get($model,$key,$value,$attributes){return 'read:'.$value;}
    public function set($model,$key,$value,$attributes){return $value;}
    public function serialize($model,$key,$value,$attributes){return ['custom'=>$value];}
}
ROWS);
    require $root.'/app/Rows.php';
    (new Compiler)->run(new Configuration($root, output: '.elide', passes: ['models'], intrinsics: ['framework.stock-helpers']));
    if (! is_file($root.'/.elide/framework/HasAttributes.php')) {
        if (InstalledVersions::getReference('laravel/framework') === '7129f8a374a0fa604800440050edb827a3d9113e'
            && hash_file('sha256', (new ReflectionClass(ReflectionClosure::class))->getFileName()) === 'f747b235be3c75abac27c65f1665d96ca72746f54be433c5ce2745ad3961e44f') {
            throw new RuntimeException('Expected the reviewed serialization protocol.');
        }
        echo "SKIP unsupported serialization SDK.\n";

        return;
    }
    (new Compiler)->run(new Configuration($root, output: '.plain', passes: ['models']));
    if (is_file($root.'/.plain/framework/HasAttributes.php') || is_file($root.'/.plain/framework/PreventsCircularRecursion.php')) {
        throw new RuntimeException('Unexpected serialization plan without the stock helper contract.');
    }
    $result = [];
    foreach (['native', 'compiled', 'preload', 'late-native', 'late-compiled'] as $mode) {
        $cmd = [PHP_BINARY];
        foreach (['opcache.enable_cli', 'opcache.jit', 'opcache.jit_buffer_size'] as $setting) {
            $cmd[] = '-d';
            $cmd[] = $setting.'='.ini_get($setting);
        }
        $process = proc_open([...$cmd, '-d', 'opcache.file_update_protection=0', __FILE__, $mode, $root], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $result[$mode] = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0 || $err !== '') {
            throw new RuntimeException($mode.' failed '.$err.substr($result[$mode], 0, 600));
        }
        json_decode($result[$mode], true, flags: JSON_THROW_ON_ERROR);
    }
    if ($result['late-native'] !== $result['late-compiled'] || json_decode($result['late-native'], true)[2] !== 0) {
        throw new RuntimeException('Sparse model bound a late class helper.');
    }
    unset($result['late-native'],$result['late-compiled']);
    if (count(array_unique($result)) !== 1) {
        throw new RuntimeException('Model serialization differential failed.');
    }
    echo "PASS live cast, recursive serialization, callback and preloaded-path parity.\n";
} finally {
    Filesystem::remove($root);
}
