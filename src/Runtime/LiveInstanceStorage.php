<?php

declare(strict_types=1);

namespace Elide\Runtime;

/** Immutable class metadata only; policy literal belongs to the verified artifact. */
final class LiveInstanceStorage
{
    public static function accepts(object $app, array $policy): bool
    {
        if (! DefinitionPlan::accepts('Illuminate\\Foundation\\Application', $policy['definitions'])
            || ! DefinitionPlan::accepts('Illuminate\\Container\\Container', $policy['definitions'])) {
            return false;
        }
        $files = array_map(DefinitionPlan::frameworkFile(...), $policy['files']);
        $class = new \ReflectionClass($app);
        if ($class->hasMethod('__isset')) {
            return false;
        }
        if ($class->hasMethod('__get') && ($class->getMethod('__get')->getDeclaringClass()->getName() !== 'Illuminate\Container\Container' || $class->getMethod('__get')->getFileName() !== $files['container'])) {
            return false;
        }
        // Definition identity must match the verified artifact's owned source map.
        foreach (['application' => 'Illuminate\Foundation\Application', 'container' => 'Illuminate\Container\Container'] as $role => $base) {
            $reflection = new \ReflectionClass($base);
            if ($reflection->getFileName() !== $files[$role]) {
                return false;
            }
        }
        foreach ([
            'make' => 'application', 'resolve' => 'application',
            'loadDeferredProviderIfNeeded' => 'application', 'isDeferredService' => 'application',
            'getAlias' => 'container', 'fireBeforeResolvingCallbacks' => 'container',
            'fireBeforeCallbackArray' => 'container', 'getContextualConcrete' => 'container',
            'findInContextualBindings' => 'container',
        ] as $method => $role) {
            $reflection = $class->getMethod($method);
            $owner = $role === 'application' ? 'Illuminate\Foundation\Application' : 'Illuminate\Container\Container';
            if ($reflection->getDeclaringClass()->getName() !== $owner || $reflection->getFileName() !== $files[$role]) {
                return false;
            }
        }
        foreach (['aliases', 'instances', 'contextual', 'globalBeforeResolvingCallbacks', 'beforeResolvingCallbacks', 'deferredServices', ...($policy['legacy_context'] ? ['buildStack', 'abstractAliases'] : [])] as $property) {
            $reflection = $class->getProperty($property);
            $owner = $property === 'deferredServices' ? 'Illuminate\Foundation\Application' : 'Illuminate\Container\Container';
            if ($reflection->isPrivate() || $reflection->isStatic() || $reflection->getHooks() !== [] || $reflection->getDeclaringClass()->getName() !== $owner) {
                return false;
            }
        }

        return true;
    }
}
