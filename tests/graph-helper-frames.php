<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Generated\GraphDefinition;
use Elide\Runtime\GraphPolicy;
use Elide\Support\Filesystem;
use Illuminate\Container\Container;

class FrameLeaf {}
class FrameOtherLeaf extends FrameLeaf {}
class FrameEntry
{
    public function __construct(public FrameLeaf $leaf) {}
}
trait FrameHooks
{
    public string $scenario = '';

    public array $events = [];

    public function opaqueInstances(): void
    {
        $this->instances = new FrameInstances;
    }

    protected function getScopedTyped(ReflectionClass|string $reflection): ?string
    {
        $name = $reflection instanceof ReflectionClass ? $reflection->getName() : $reflection;
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'];
        if ($name === FrameLeaf::class && $this->scenario === 'scoped') {
            $this->events[] = ['scoped', $caller];

            return $caller === 'isShared' ? null : 'singleton';
        }

        return parent::getScopedTyped($reflection);
    }

    protected function getConcreteBindingFromAttributes($abstract)
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'];
        if ($abstract === FrameLeaf::class && in_array($this->scenario, ['binding', 'exception'], true)) {
            $this->events[] = ['binding', $caller];
            if ($this->scenario === 'exception' && $caller === 'getConcrete') {
                throw new RuntimeException('native-attribute-frame');
            }

            return $caller === 'getConcrete' ? FrameLeaf::class : FrameOtherLeaf::class;
        }

        return parent::getConcreteBindingFromAttributes($abstract);
    }
}
class FrameNative extends Container
{
    use FrameHooks;
}
/** Deliberately opaque storage: returning the wrong dependency is observable. */
class FrameInstances implements ArrayAccess
{
    public function offsetExists(mixed $offset): bool
    {
        return $offset === FrameLeaf::class && str_starts_with(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'], '__elideGraph_');
    }

    public function offsetGet(mixed $offset): mixed
    {
        return new FrameOtherLeaf;
    }

    public function offsetSet(mixed $offset, mixed $value): void {}

    public function offsetUnset(mixed $offset): void {}
}
function frameOutcome(Container $container, string $scenario): array
{
    $container->scenario = $scenario;
    // Laravel 12's legacy concrete getter consults attributes only with an environment resolver.
    $container->resolveEnvironmentUsing(static fn () => 'testing');
    if ($scenario === 'mutable') {
        // Populate the generated class-policy cache while storage is still an array.
        $container->make(FrameEntry::class);
        if ($container instanceof Elide\Generated\Container) {
            $cache = (new ReflectionClass(Elide\Generated\Container::class))->getStaticPropertyValue('__elideGraphPolicies');
            if (($cache[$container::class] ?? null) !== true) {
                throw new RuntimeException('Mutable storage control did not warm the class-policy cache.');
            }
        }
    }
    if (in_array($scenario, ['opaque', 'mutable'], true)) {
        $container->opaqueInstances();
    }
    try {
        $first = $container->make(FrameEntry::class);
        $second = $container->make(FrameEntry::class);

        return ['values', $first->leaf::class, $second->leaf::class, $first->leaf === $second->leaf, $container->events];
    } catch (RuntimeException $error) {
        return ['error', $error::class, $error->getMessage(), $container->events];
    }
}

$root = sys_get_temp_dir().'/elide-graph-frames-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
mkdir($root.'/app');
try {
    $stages = in_array('--stages', $argv, true);
    (new Compiler)->run(new Configuration($root, classes: [FrameEntry::class, FrameLeaf::class, FrameOtherLeaf::class], passes: ['container', 'graphs'], intrinsics: ['framework.stock-helpers', ...($stages ? ['graphs.stages'] : [])]));
    require $root.'/.elide/autoload.php';
    eval('class FrameGenerated extends \\Elide\\Generated\\Container { use \\FrameHooks; }');
    if (GraphDefinition::POLICY['inline_stages'] !== $stages || GraphDefinition::POLICY['pure']) {
        throw new RuntimeException('Requested ordinary/stages graph policy was not produced.');
    }
    $failures = [];
    foreach (['scoped', 'binding', 'exception', 'opaque', 'mutable'] as $scenario) {
        $native = frameOutcome(new FrameNative, $scenario);
        $expected = match ($scenario) {
            'scoped' => ['values', FrameLeaf::class, FrameLeaf::class, false, [['scoped', 'isShared'], ['scoped', 'isShared']]],
            'binding' => ['values', FrameLeaf::class, FrameLeaf::class, false, [['binding', 'getConcrete'], ['binding', 'getConcrete']]],
            'exception' => ['error', RuntimeException::class, 'native-attribute-frame', [['binding', 'getConcrete']]],
            default => ['values', FrameLeaf::class, FrameLeaf::class, false, []],
        };
        if ($native !== $expected) {
            throw new RuntimeException('Native regression control changed: '.json_encode([$scenario, $native], JSON_THROW_ON_ERROR));
        }
        $generated = new FrameGenerated;
        if (! GraphPolicy::accepts($generated, GraphDefinition::POLICY)) {
            throw new RuntimeException('Real graph policy rejected the regression fixture.');
        }
        $actual = frameOutcome($generated, $scenario);
        $cache = (new ReflectionClass(Elide\Generated\Container::class))->getStaticPropertyValue('__elideGraphPolicies');
        if (($cache[$generated::class] ?? null) !== true) {
            throw new RuntimeException('Graph class policy was not exercised/cached.');
        }
        if ($actual !== $native) {
            $failures[$scenario] = ['native' => $native, 'generated' => $actual];
        }
    }
    if ($failures !== []) {
        throw new RuntimeException('Native graph helper behavior changed: '.json_encode($failures, JSON_THROW_ON_ERROR));
    }
    echo "PASS native graph scope lifetime, binding, exception and live opaque-instance fallback\n";
} finally {
    Filesystem::remove($root);
}
