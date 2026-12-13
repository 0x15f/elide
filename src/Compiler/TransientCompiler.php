<?php

declare(strict_types=1);

namespace Elide\Compiler;

use LogicException;

/** Bypass only an inert preamble. The native stack, bindings, events and cleanup stay live. */
final class TransientCompiler
{
    private const CONTAINER = 'Illuminate\\Container\\Container';

    /** @return array<int, string> Insertions before the exact native resolve statements. */
    public static function insertions(string $definition): array
    {
        try {
            foreach (LiveInstanceProtocol::METHODS[self::CONTAINER] as $name => $recipe) {
                if (! NativeMethod::matches(NativeMethod::read(self::CONTAINER, $name), $recipe)) {
                    return [];
                }
            }
        } catch (LogicException|\ReflectionException) {
            return [];
        }

        // In this exact protocol statement 5 pushes the overrides. Keep it and
        // every subsequent statement on its original line, even on a fast hit.
        return [
            0 => str_replace('__DEFINITION__', $definition, <<<'SOURCE'
static $__elideTransientPolicies = [];
if ($parameters === [] && \is_string($abstract)
    && ($__elideTransientPolicies[$this::class] ??= \Elide\Runtime\TransientPolicy::accepts($this, __DEFINITION__))
    && isset($this->aliases, $this->instances, $this->contextual, $this->globalBeforeResolvingCallbacks, $this->beforeResolvingCallbacks)
    && \is_array($this->aliases) && ! isset($this->aliases[$abstract])
    && \is_array($this->instances) && ! isset($this->instances[$abstract])
    && $this->contextual === [] && $this->globalBeforeResolvingCallbacks === [] && $this->beforeResolvingCallbacks === []) {
    $concrete = null; $needsContextualBuild = false;
} else {
SOURCE),
            5 => '}',
        ];
    }
}
