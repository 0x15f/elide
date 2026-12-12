<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Generated\GraphDefinition;
use Elide\Runtime\GraphPolicy;
use Elide\Support\Filesystem;
use Illuminate\Container\Container;

class GetterLeaf {}
class GetterOtherLeaf extends GetterLeaf {}
class GetterEntry
{
    public function __construct(public GetterLeaf $leaf) {}
}
trait GetterConcrete
{
    public array $events = [];

    protected function getConcrete($abstract)
    {
        if ($abstract === GetterLeaf::class) {
            $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'];
            $this->events[] = $caller;

            return $caller === 'resolve' ? GetterLeaf::class : GetterOtherLeaf::class;
        }

        return parent::getConcrete($abstract);
    }
}
trait GetterShared
{
    public array $events = [];

    public function isShared($abstract)
    {
        if ($abstract === GetterLeaf::class) {
            $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'];
            $this->events[] = $caller;

            return $caller !== 'resolve';
        }

        return parent::isShared($abstract);
    }
}
trait GetterExtenders
{
    public array $events = [];

    protected function getExtenders($abstract)
    {
        if ($abstract === GetterLeaf::class) {
            $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'];
            $this->events[] = $caller;
            if ($caller !== 'resolve') {
                return [static fn ($object, $container) => new GetterOtherLeaf];
            }
        }

        return parent::getExtenders($abstract);
    }
}
function getterOutcome(Container $container): array
{
    $first = $container->make(GetterEntry::class);
    $second = $container->make(GetterEntry::class);

    return [$first->leaf::class, $second->leaf::class, $first->leaf === $second->leaf, $container->events];
}

$root = sys_get_temp_dir().'/elide-getter-overrides-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
mkdir($root.'/app');
try {
    $stages = in_array('--stages', $argv, true);
    (new Compiler)->run(new Configuration($root, classes: [GetterEntry::class, GetterLeaf::class, GetterOtherLeaf::class], passes: ['container', 'graphs'], intrinsics: ['framework.stock-helpers', ...($stages ? ['graphs.stages'] : [])]));
    require $root.'/.elide/autoload.php';
    if (GraphDefinition::POLICY['inline_stages'] !== $stages || GraphDefinition::POLICY['pure']) {
        throw new RuntimeException('Requested ordinary/stages policy was not produced.');
    }
    $failures = [];
    foreach (['Concrete', 'Shared', 'Extenders'] as $helper) {
        eval('class GetterNative'.$helper.' extends \\Illuminate\\Container\\Container { use \\Getter'.$helper.'; }');
        eval('class GetterGenerated'.$helper.' extends \\Elide\\Generated\\Container { use \\Getter'.$helper.'; }');
        $nativeClass = 'GetterNative'.$helper;
        $generatedClass = 'GetterGenerated'.$helper;
        $native = getterOutcome(new $nativeClass);
        if ($native !== [GetterLeaf::class, GetterLeaf::class, false, ['resolve', 'resolve']]) {
            throw new RuntimeException('Native getter control changed: '.json_encode([$helper, $native], JSON_THROW_ON_ERROR));
        }
        $generated = new $generatedClass;
        $accepted = GraphPolicy::accepts($generated, GraphDefinition::POLICY);
        $actual = getterOutcome($generated);
        $cache = (new ReflectionClass(Elide\Generated\Container::class))->getStaticPropertyValue('__elideGraphPolicies');
        if ($accepted || ($cache[$generated::class] ?? null) !== false || $actual !== $native) {
            $failures[$helper] = ['native' => $native, 'generated' => $actual, 'policy_accepted' => $accepted, 'cached_policy' => $cache[$generated::class] ?? null];
        }
    }
    if ($failures !== []) {
        throw new RuntimeException('Graph getter overrides bypassed native resolution: '.json_encode($failures, JSON_THROW_ON_ERROR));
    }
    echo "PASS direct concrete, shared and extender overrides retain native resolution and frames\n";
} finally {
    Filesystem::remove($root);
}
