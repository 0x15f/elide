<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Diagnostic;
use Elide\Source\Definition;
use Elide\Source\Metadata;
use LogicException;
use ReflectionClass;

/** Produce a prefix for the existing surgical Container overlay, never a second map. */
final class LiveInstanceCompiler
{
    public array $diagnostics = [];

    public function prefix(string $root, bool $stockHelpers): ?string
    {
        if (! $stockHelpers) {
            return null;
        }
        try {
            $definitions = $files = [];
            foreach (LiveInstanceProtocol::METHODS as $class => $methods) {
                foreach ($methods as $name => $source) {
                    if (! NativeMethod::matches(NativeMethod::read($class, $name), $source, ...($class === 'Illuminate\\Container\\Container' ? (LiveInstanceProtocol::LEGACY_METHODS[$name] ?? []) : []))) {
                        throw new LogicException('Unsupported live-instance native protocol: '.$class.'::'.$name);
                    }
                }
                $reflection = new ReflectionClass($class);
                Metadata::useClass($reflection);
                $definitions += Definition::of($reflection, $root);
                $files[$class === 'Illuminate\\Container\\Container' ? 'container' : 'application'] = $reflection->getFileName();
            }
            $legacyContext = NativeMethod::matches(NativeMethod::read('Illuminate\\Container\\Container', 'getContextualConcrete'), ...LiveInstanceProtocol::LEGACY_METHODS['getContextualConcrete']);
            $policy = var_export(['definitions' => $definitions, 'files' => $files, 'legacy_context' => $legacyContext], true);
            $legacyGuard = $legacyContext
                ? ' && isset($this->buildStack, $this->abstractAliases) && $this->buildStack === [] && \\is_array($this->abstractAliases) && empty($this->abstractAliases[$abstract])'
                : '';

            $prefix = 'static $__elideLivePolicies = []; if ($parameters === [] && \\is_string($abstract)'
                .' && $this instanceof \\Illuminate\\Foundation\\Application'
                .' && ($__elideLivePolicies[$this::class] ??= \\Elide\\Runtime\\LiveInstanceStorage::accepts($this, '.$policy.'))'
                .' && isset($this->instances, $this->aliases, $this->contextual, $this->globalBeforeResolvingCallbacks, $this->beforeResolvingCallbacks, $this->deferredServices)'
                .' && \\is_array($this->instances) && isset($this->instances[$abstract])'
                .' && \\is_array($this->aliases) && ! isset($this->aliases[$abstract])'
                .' && $this->contextual === [] && $this->globalBeforeResolvingCallbacks === [] && $this->beforeResolvingCallbacks === []'
                .' && \\is_array($this->deferredServices)'.$legacyGuard.') { $GLOBALS["ELIDE_COMPONENT_DI_HITS"] = ($GLOBALS["ELIDE_COMPONENT_DI_HITS"] ?? 0) + 1; return $this->instances[$abstract]; } ';
            $this->diagnostics[] = new Diagnostic('container-live-instances', 'compiled', 'Illuminate\\Container\\Container::make', 'Current live instances only; exact source protocol, native owners and plain empty callback/context storage.');

            return $prefix;
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('container-live-instances', 'fallback', 'Illuminate\\Container\\Container::make', $error->getMessage());

            return null;
        }
    }
}
