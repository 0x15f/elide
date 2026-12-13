<?php

declare(strict_types=1);

namespace Elide\Runtime;

use ReflectionClass;

/** Receiver declarations only; callback maps and service objects are never retained. */
final class ContainerCallbackPolicy
{
    public static function accepts(object $container, array $definition): bool
    {
        $owner = 'Illuminate\\Container\\Container';
        // All four probes are new calls in the callback fast path. The native
        // dispatcher can run even when one is disabled or replaced by user code.
        foreach (['count', 'is_array', 'is_string', 'is_object'] as $builtin) {
            if (! \function_exists($builtin) || ! (new \ReflectionFunction($builtin))->isInternal()) {
                return false;
            }
        }
        if (! DefinitionPlan::accepts($owner, $definition)) {
            return false;
        }
        $class = new ReflectionClass($container);
        if ($class->hasMethod('__isset') || ($class->hasMethod('__get') && $class->getMethod('__get')->getDeclaringClass()->getName() !== $owner)) {
            return false;
        }
        foreach (['fireResolvingCallbacks', 'fireAfterResolvingCallbacks', 'getCallbacksForType', 'fireCallbackArray'] as $name) {
            if ($class->getMethod($name)->getDeclaringClass()->getName() !== $owner) {
                return false;
            }
        }
        foreach (['globalResolvingCallbacks', 'resolvingCallbacks', 'globalAfterResolvingCallbacks', 'afterResolvingCallbacks'] as $name) {
            if (! $class->hasProperty($name)) {
                return false;
            }
            $property = $class->getProperty($name);
            if ($property->getDeclaringClass()->getName() !== $owner || $property->isPrivate() || $property->isStatic()
                || $property->getHooks() !== []) {
                return false;
            }
        }

        return true;
    }
}
