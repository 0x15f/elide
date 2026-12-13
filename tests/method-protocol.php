<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Compiler\MethodPolicyProtocol;
use Elide\Configuration;
use Elide\Generated\MethodDefinitions;
use Elide\Support\Filesystem;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\ContextualAttribute;

trait MethodProtocolAttributeBehavior
{
    public static array $events = [];

    public function __construct()
    {
        self::$events[] = 'new';
    }

    public static function resolve(self $attribute, $container, ?ReflectionParameter $parameter = null): string
    {
        self::$events[] = ['resolve', $parameter?->getName()];

        return 'attribute';
    }
}
#[Attribute(Attribute::TARGET_PARAMETER)]
class MethodProtocolAttribute implements ContextualAttribute
{
    use MethodProtocolAttributeBehavior;
}
class MethodProtocolLeaf {}
class MethodProtocolEmpty
{
    public static Closure $onBuild;

    public function __construct()
    {
        (self::$onBuild)(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['class']);
    }
}
class MethodProtocolTarget
{
    public function emptySignature(): array
    {
        return [debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['class'], func_get_args()];
    }

    public function one(MethodProtocolLeaf $leaf): array
    {
        return [$leaf::class, array_slice(func_get_args(), 1)];
    }

    public function variadic(MethodProtocolLeaf ...$leaves): array
    {
        return array_keys($leaves);
    }

    public function referenced(string &$value): string
    {
        return $value .= '-changed';
    }

    public function success(#[MethodProtocolAttribute] string $text, ?MethodProtocolLeaf $leaf = null, string $label = 'default'): array
    {
        return [$text, $leaf === null ? null : $leaf::class, $label];
    }

    public function failure(#[MethodProtocolAttribute] string $text): void
    {
        throw new RuntimeException('method failure');
    }

    public function missing(string $value): void {}
}

$root = sys_get_temp_dir().'/elide-method-protocol-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
mkdir($root.'/app');
try {
    (new Compiler)->run(new Configuration($root, classes: [MethodProtocolTarget::class, MethodProtocolEmpty::class], passes: ['container', 'methods'], intrinsics: ['framework.stock-helpers']));
    if (MethodProtocolAttribute::$events !== []) {
        throw new RuntimeException('Method planning instantiated an attribute.');
    }
    // Application functions must not intercept compiler-owned dispatch predicates.
    foreach (['is_string', 'is_array', 'is_object', 'count', 'array_key_exists', 'array_merge', 'array_values', 'array_pop'] as $helper) {
        eval('namespace Elide\\Generated; function '.$helper.'(...$arguments) { throw new \\LogicException("Intercepted '.$helper.'"); }');
    }
    require $root.'/.elide/autoload.php';
    if (! isset(MethodDefinitions::TYPES[MethodProtocolTarget::class])) {
        throw new RuntimeException('Installed method cases were not compiled.');
    }
    if (! ((new Elide\Generated\Container)->build(MethodProtocolTarget::class) instanceof MethodProtocolTarget)) {
        throw new RuntimeException('Generated constructor dispatch failed.');
    }
    $observations = [];
    foreach ([Container::class, Elide\Generated\Container::class] as $type) {
        $container = new $type;
        $stack = new ReflectionProperty(Container::class, 'buildStack');
        $stack->setValue($container, [4 => 'outer']);
        $compiled = $type === Elide\Generated\Container::class;
        $row = [];
        MethodProtocolEmpty::$onBuild = static function ($owner) use ($compiled, $type, $stack, $container, &$row): void {
            if ($compiled && $owner !== $type) {
                throw new RuntimeException('Zero-argument build bypassed the generated dispatcher.');
            }
            $row[] = $stack->getValue($container);
            throw new RuntimeException('constructor failed');
        };
        try {
            $container->build(MethodProtocolEmpty::class);
            throw new RuntimeException('Expected constructor failure.');
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'constructor failed') {
                throw $error;
            }
        }
        $target = new MethodProtocolTarget;
        foreach ([[], [7 => 'first', 'extra' => 'second', 1 => 'last']] as $extras) {
            [$owner, $row[]] = $container->call([$target, 'emptySignature'], $extras);
            if ($compiled && $owner !== $type) {
                throw new RuntimeException('Empty method bypassed the generated dispatcher.');
            }
            $row[] = $container->call([$target, 'one'], $extras);
        }
        $row[] = $container->call([$target, 'one'], [MethodProtocolLeaf::class => new MethodProtocolLeaf]);
        $value = 'value';
        $row[] = [$container->call([$target, 'referenced'], ['value' => &$value]), $value];
        $container->bind(MethodProtocolLeaf::class, static fn () => ['named' => new MethodProtocolLeaf, 4 => new MethodProtocolLeaf]);
        $row[] = $container->call([$target, 'variadic']);
        $row[] = $stack->getValue($container);
        $observations[] = $row;
    }
    if ($observations[0] !== $observations[1]) {
        throw new RuntimeException('Empty signatures, stack cleanup, extra arguments, references or variadic keys diverged.');
    }
    $rows = [];
    foreach ([Container::class, Elide\Generated\Container::class] as $type) {
        $row = [];
        foreach (['success', 'override', 'factory', 'failure', 'missing'] as $scenario) {
            $container = new $type;
            MethodProtocolAttribute::$events = [];
            $container->afterResolvingAttribute(MethodProtocolAttribute::class, static function ($attribute, $value) {
                MethodProtocolAttribute::$events[] = ['after', $value];
            });
            $method = match ($scenario) {
                'failure' => 'failure', 'missing' => 'missing', default => 'success'
            };
            $callback = $scenario === 'factory' ? MethodProtocolTarget::class.'@'.$method : [new MethodProtocolTarget, $method];
            try {
                $result = $container->call($callback, $scenario === 'override' ? ['text' => 'explicit', 'label' => 'changed'] : []);
                $error = null;
            } catch (Throwable $exception) {
                $result = null;
                $error = [$exception::class, $exception->getMessage()];
            }
            $stack = (new ReflectionProperty(Container::class, 'buildStack'))->getValue($container);
            $row[$scenario] = [$result, $error, MethodProtocolAttribute::$events, $stack];
        }
        $rows[] = $row;
    }
    if ($rows[0] !== $rows[1]) {
        throw new RuntimeException('Compiled method values, attributes, errors or failed-call cleanup differ: '.json_encode($rows, JSON_THROW_ON_ERROR));
    }
    $policy = MethodPolicyProtocol::capture();
    $stack = $rows[1]['failure'][3];
    if (($policy['cleanup_on_failure'] && $stack !== []) || (! $policy['cleanup_on_failure'] && $stack !== [MethodProtocolTarget::class])) {
        throw new RuntimeException('The installed failed-call stack protocol was not exercised.');
    }
    echo "PASS installed method attributes, one/two-argument resolution, overrides, defaults, errors and failure cleanup\n";
} finally {
    Filesystem::remove($root);
}
