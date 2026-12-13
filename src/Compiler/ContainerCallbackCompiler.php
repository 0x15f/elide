<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Diagnostic;
use Elide\Runtime\FrameworkOverlay;
use Elide\Source\Definition;
use Elide\Source\Metadata;
use Elide\Source\Syntax;
use LogicException;
use PhpParser\Node;
use ReflectionClass;

/** A surgical SDK-body prefix preserves native closure source ranges and helper binding. */
final class ContainerCallbackCompiler
{
    public array $diagnostics = [];

    /** @param null|list<Node\Stmt> $resolveBody A separately source-proved resolver recipe. */
    public function compile(string $root, ?array $resolveBody = null, bool $callbacks = true, ?string $makePrefix = null): array
    {
        $class = 'Illuminate\\Container\\Container';
        $empty = ['files' => [], 'map' => []];
        if (! $callbacks && $resolveBody === null && $makePrefix === null) {
            return $empty;
        }
        try {
            // Reuse declaration-purity validation, without qualifying untouched SDK helpers.
            $framework = new FrameworkClass($class, $root, 'framework/Container.php');
            if ($callbacks) {
                foreach (self::PROTOCOLS as $name => $source) {
                    $method = $framework->declaration->getMethod($name);
                    if ($method === null || ! NativeMethod::matches($method, $source)) {
                        throw new LogicException('Installed container callback protocol is unsupported.');
                    }
                }
            }
            $reflection = new ReflectionClass($class);
            $file = $reflection->getFileName();
            if ($file === false) {
                throw new LogicException('Container callback source is unavailable.');
            }
            Metadata::useClass($reflection);
            $definition = var_export(Definition::of($reflection, $root), true);
            $prefix = 'static $__elideCallbackPolicies = [];'.
                'if (($__elideCallbackPolicies[$this::class] ??= \\Elide\\Runtime\\ContainerCallbackPolicy::accepts($this, '.$definition.'))'.
                ' && ('.GraphCallbackRecipe::condition('$abstract').')) { return; } ';
            $original = str_starts_with($file, $root.'/') ? ['project' => substr($file, strlen($root) + 1)] : ['external' => $file];
            $traits = [];
            foreach ($framework->declaration->stmts as $statement) {
                if ($statement instanceof Node\Stmt\TraitUse) {
                    foreach ($statement->traits as $trait) {
                        $traits[] = $trait->toString();
                    }
                }
            }
            $interfaces = array_map(static fn ($interface) => $interface->toString(), $framework->declaration->implements);
            $guard = '\\Elide\\Runtime\\FrameworkOverlay::prepare('.var_export($class, true).', '.var_export($original, true).', '.var_export($traits, true).', '.$definition.', '.var_export($interfaces, true).')';
            $insertions = $makePrefix !== null && $resolveBody === null ? TransientCompiler::insertions($definition) : [];
            $source = MethodBodySource::render($file, $class, bodies: $resolveBody === null ? [] : ['resolve' => $resolveBody],
                prefixes: ($callbacks ? ['fireResolvingCallbacks' => $prefix] : []) + ($makePrefix === null ? [] : ['make' => $makePrefix]), guard: $guard, insertions: $insertions === [] ? [] : ['resolve' => $insertions]);
            if ($insertions !== []) {
                $this->diagnostics[] = new Diagnostic('container-transients', 'compiled', $class.'::resolve', 'Warm transient preamble preserves the native stack and live construction.');
            }
            if ($makePrefix !== null && $resolveBody === null && $insertions === []) {
                // Laravel 12 performs stack-sensitive contextual lookup even with
                // an empty map. This optional optimization is inapplicable there.
                $legacy = NativeMethod::matches(NativeMethod::read($class, 'getContextualConcrete'), ...LiveInstanceProtocol::LEGACY_METHODS['getContextualConcrete']);
                $this->diagnostics[] = $legacy
                    ? new Diagnostic('container-transients', 'skipped', $class.'::resolve', 'Native contextual lookup observes the build stack.')
                    : new Diagnostic('container-transients', 'fallback', $class.'::resolve', 'Unsupported transient resolver protocol.');
            }
            if ($callbacks) {
                $this->diagnostics[] = new Diagnostic('container-callbacks', 'compiled', $class.'::fireResolvingCallbacks',
                    'Live irrelevant callback maps skip empty dispatch frames; matches, overrides, hooks and preloaded SDK declarations retain native behavior.');
            }
            if ($resolveBody !== null) {
                $this->diagnostics[] = new Diagnostic('container-resolver', 'compiled', $class.'::resolve',
                    'The separately verified resolver body keeps native declaration and closure source ranges.');
            }

            $entry = ['file' => 'framework/Container.php', 'original' => $original, 'allow_loaded' => true];
            $builtins = ['is_null', 'class_exists'];
            // The live prefix is emitted only under the stock-helper contract.
            if ($makePrefix !== null && in_array(Syntax::digest($file), [
                'fae6eca6d7d0421c9d9d237349eb91ecdd5b33caebfa6fe3befc019f5f57daf8',
                'f9d84127dfb36836a5b54c6c1620f12cfb8a794e516e3c2b2f9c06999c9c359f',
            ], true) && FrameworkOverlay::stockBuiltins($class, $builtins)) {
                $entry['builtins'] = $builtins;
                $source = str_replace('namespace Illuminate\\Container;', 'namespace Illuminate\\Container; use function is_null;', $source, $replacements);
                if ($replacements !== 1) {
                    throw new LogicException('Ambiguous builtin specialization site.');
                }
                // Retain isShared's live autoload and scope checks in their original order.
                $source = str_replace('if (! class_exists($abstract)) {', 'if (! \\class_exists($abstract)) {', $source, $lookups);
                if ($lookups !== 1) {
                    throw new LogicException('Ambiguous shared-service class lookup.');
                }
            }

            return ['files' => ['framework/Container.php' => $source], 'map' => [$class => $entry]];
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('container-callbacks', 'fallback', $class.'::fireResolvingCallbacks', $error->getMessage());

            return $empty;
        }
    }

    private const PROTOCOLS = [
        'fireResolvingCallbacks' => 'protected function fireResolvingCallbacks($abstract, $object) { $this->fireCallbackArray($object, $this->globalResolvingCallbacks); $this->fireCallbackArray($object, $this->getCallbacksForType($abstract, $object, $this->resolvingCallbacks)); $this->fireAfterResolvingCallbacks($abstract, $object); }',
        'fireAfterResolvingCallbacks' => 'protected function fireAfterResolvingCallbacks($abstract, $object) { $this->fireCallbackArray($object, $this->globalAfterResolvingCallbacks); $this->fireCallbackArray($object, $this->getCallbacksForType($abstract, $object, $this->afterResolvingCallbacks)); }',
        'getCallbacksForType' => 'protected function getCallbacksForType($abstract, $object, array $callbacksPerType) { $results = []; foreach ($callbacksPerType as $type => $callbacks) { if ($type === $abstract || $object instanceof $type) { $results = array_merge($results, $callbacks); } } return $results; }',
        'fireCallbackArray' => 'protected function fireCallbackArray($object, array $callbacks) { foreach ($callbacks as $callback) { $callback($object, $this); } }',
    ];
}
