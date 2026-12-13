<?php

declare(strict_types=1);

namespace Elide\Runtime;

use ReflectionClass;

final class TransientPolicy
{
    public static function accepts(object $container, array $definition): bool
    {
        $owner = 'Illuminate\\Container\\Container';
        if (! DefinitionPlan::accepts($owner, $definition)) {
            return false;
        }
        $class = new ReflectionClass($container);
        $file = (new ReflectionClass($owner))->getFileName();
        if ($class->hasMethod('__isset') || ($class->hasMethod('__get') && $class->getMethod('__get')->getDeclaringClass()->getName() !== $owner)) {
            return false;
        }
        foreach (['getAlias', 'fireBeforeResolvingCallbacks', 'fireBeforeCallbackArray', 'getContextualConcrete'] as $name) {
            $method = $class->getMethod($name);
            if ($method->getDeclaringClass()->getName() !== $owner || $method->getFileName() !== $file) {
                return false;
            }
        }
        foreach (['aliases', 'instances', 'contextual', 'globalBeforeResolvingCallbacks', 'beforeResolvingCallbacks'] as $name) {
            if (! $class->hasProperty($name)) {
                return false;
            }
            $property = $class->getProperty($name);
            if ($property->getDeclaringClass()->getName() !== $owner || $property->isPrivate() || $property->isStatic() || $property->getHooks() !== []) {
                return false;
            }
        }

        return true;
    }
}
