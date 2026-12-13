<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Diagnostic;
use Elide\Runtime\RouteParameters;
use Elide\Source\Definition;
use Elide\Source\Metadata;
use Elide\Source\StableClass;
use Elide\Source\Syntax;
use ReflectionClass;
use ReflectionFunction;
use ReflectionNamedType;

final class ControllerCompiler
{
    public array $diagnostics = [];

    public function compile(array $classes, ?string $root = null, bool $stockHelpers = false): string
    {
        $cases = [];
        $definitions = [];
        $scan = $stockHelpers ? self::scanPlan($root) : null;
        if (! (new ReflectionClass('Illuminate\\Container\\Container'))->hasMethod('fireAfterResolvingAttributeCallbacks')) {
            $classes = [];
            $this->diagnostics[] = new Diagnostic('controllers', 'fallback', 'attribute callbacks', 'Installed container has no attribute callback API; route dependency resolution remains native.');
        }
        foreach (array_unique($classes) as $class) {
            try {
                $reflection = new ReflectionClass($class);
            } catch (\ReflectionException) {
                continue;
            }
            if (! $reflection->isInstantiable() || $reflection->isAnonymous() || $reflection->getFileName() === false || ! is_file($reflection->getFileName()) || ! StableClass::supports($reflection)) {
                continue;
            }
            $class = $reflection->getName();
            $definition = Definition::of($reflection, $root);
            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isStatic() || $method->isConstructor() || $method->isDestructor() || $method->isAbstract()

                    || (str_starts_with($method->getName(), '__') && $method->getName() !== '__invoke')) {
                    continue;
                }
                $body = [];
                $attributed = $scanNeeded = false;
                foreach ($method->getParameters() as $key => $parameter) {
                    $type = $parameter->getType();
                    if ($parameter->getAttributes() !== []) {
                        $attributed = true;
                        $body[] = '                $elideParameter = $elideParameters['.$key.'];'."\n".
                            '                $elideInstance = $this->transformDependency($elideParameter, $parameters, $skippableValue);'."\n".
                            '                if ($elideInstance !== $skippableValue) {'."\n".
                            '                    $injected++; $this->spliceIntoParameters($parameters, '.$key.', $elideInstance);'."\n".
                            '                } elseif (! isset($values['.$key.' - $injected]) && $elideParameter->isDefaultValueAvailable()) {'."\n".
                            '                    $this->spliceIntoParameters($parameters, '.$key.', $elideParameter->getDefaultValue());'."\n                }\n".
                            '                $this->container->fireAfterResolvingAttributeCallbacks($elideParameter->getAttributes(), $elideInstance);';

                        continue;
                    }
                    $body[] = '                $elideInstance = $skippableValue;';
                    try {
                        $defaultCode = $parameter->isDefaultValueAvailable() ? DefaultExpression::for($parameter) : 'null';
                    } catch (\LogicException|\ReflectionException $error) {
                        $this->diagnostics[] = new Diagnostic('controllers', 'fallback', $class.'::'.$method->getName(), $error->getMessage());

                        continue 2;
                    }
                    $fallback = $parameter->isDefaultValueAvailable()
                        ? 'if (! isset($values['.$key.' - $injected])) { $this->spliceIntoParameters($parameters, '.$key.', '.$defaultCode.'); }' : '';
                    if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                        $name = $type->getName();
                        if ($name === 'self') {
                            $name = $parameter->getDeclaringClass()->getName();
                        } elseif ($name === 'parent') {
                            $name = ($parent = $parameter->getDeclaringClass()->getParentClass()) === false ? 'parent' : $parent->getName();
                        }
                        $typeKey = $name === 'parent' ? var_export($name, true) : '\\'.$name.'::class';
                        $value = $parameter->isDefaultValueAvailable() ? '($elideEnum ? '.$defaultCode.' : null)' : '$this->container->make('.$typeKey.')';
                        $check = '$this->alreadyInParameters('.$typeKey.', $parameters)';
                        if ($scan !== null) {
                            $scanNeeded = true;
                            // Drop the temporary before any resolver, callback or parameter splice can run.
                            $body[] = '                if ($elideScan) {'."\n".
                                '                    $elideBound = false;'."\n".
                                '                    foreach ($parameters as $elideValue) {'."\n".
                                '                        if ($elideValue instanceof ('.$typeKey.')) { $elideBound = true; break; }'."\n".
                                '                    }'."\n".
                                '                    unset($elideValue);'."\n".
                                '                } else { $elideBound = '.$check.'; }';
                            $check = '$elideBound';
                        }
                        $body[] = '                if (! '.$check.') {'."\n".
                            '                    $elideEnum = \\Elide\\Runtime\\RouteParameters::isEnum('.$typeKey.');'."\n".
                            '                    $elideInstance = '.$value.';'."\n".
                            '                    $this->spliceIntoParameters($parameters, '.$key.', $elideInstance); $injected++;'."\n".
                            '                }'.($fallback === '' ? '' : ' else { '.$fallback.' }');
                    } elseif ($fallback !== '') {
                        $body[] = '                '.$fallback;
                    }
                    $body[] = '                $this->container->fireAfterResolvingAttributeCallbacks([], $elideInstance);';
                }
                $key = $class.'::'.$method->getName();
                if (! isset($definitions[$class])) {
                    Metadata::useClass($reflection);
                    $definitions[$class] = $definition;
                }
                $cases[$key] = '            case '.var_export($key, true).':'."\n".
                    '                if (! (self::$__elideDefinitions[$instance::class] ??= \\Elide\\Runtime\\DefinitionPlan::accepts($instance::class, \\Elide\\Generated\\ControllerDefinitions::TYPES[$instance::class]))) { return parent::resolveClassMethodDependencies($parameters, $instance, $method); }'."\n".
                    '                $values = array_values($parameters); $injected = 0; $skippableValue = new \\stdClass;'."\n".
                    ($attributed ? '                $elideParameters = (new \\ReflectionMethod($instance, $method))->getParameters();'."\n" : '').
                    ($scanNeeded ? '                $elideScan = self::$__elideScan ??= \\Elide\\Runtime\\RouteParameters::canScan(ControllerDefinitions::SCAN);'."\n" : '').
                    implode("\n", $body)."\n".
                    '                return $parameters;';
                $this->diagnostics[] = new Diagnostic('controllers', 'compiled', $key,
                    'Route dependency metadata compiled; route model bindings and container resolution retained.');
            }
        }
        ksort($cases);
        ksort($definitions);
        $dispatcher = new ReflectionClass('Illuminate\\Routing\\ControllerDispatcher');
        Metadata::useClass($dispatcher);

        return "<?php\n\nnamespace Elide\\Generated;\n\n".
            "final class ControllerDefinitions\n{\n".
            ($scan !== null ? '    public const SCAN = '.var_export($scan, true).";\n" : '').
            '    public const TYPES = '.var_export($definitions, true).";\n".
            '    public const DISPATCHER = '.var_export(Definition::of($dispatcher, $root), true).";\n}\n\n".
            "class ControllerDispatcher extends \\Illuminate\\Routing\\ControllerDispatcher\n{\n".
            ($scan !== null ? '    private static ?bool $__elideScan = null;'."\n" : '').
            '    private static array $__elideRoutePolicies = [];'."\n".
            '    private static array $__elideDefinitions = [];'."\n".
            '    protected function resolveClassMethodDependencies(array $parameters, $instance, $method)'."\n    {\n".
            '        if (! (self::$__elideRoutePolicies[static::class] ??= \\Elide\\Runtime\\RouteParameters::stock($this, ControllerDefinitions::DISPATCHER))) { return parent::resolveClassMethodDependencies($parameters, $instance, $method); }'."\n".
            '        switch ($instance::class.\'::\'.$method) {'."\n".implode("\n", $cases)."\n        }\n".
            '        return parent::resolveClassMethodDependencies($parameters, $instance, $method);'."\n    }\n}\n";
    }

    /** The stock array branch of Arr::first returns the first instance or value(null). */
    private static function scanPlan(?string $root): ?array
    {
        $dispatcher = new ReflectionClass('Illuminate\\Routing\\ControllerDispatcher');
        if (! $dispatcher->hasMethod('alreadyInParameters') || ! RouteParameters::stockHelpers()
            || ! \function_exists('value') || ! \class_exists('Illuminate\\Support\\Arr')) {
            return null;
        }
        $method = $dispatcher->getMethod('alreadyInParameters');
        $arr = new ReflectionClass('Illuminate\\Support\\Arr');
        $helper = new ReflectionFunction('value');
        $routeFile = $method->getFileName();
        $arrFile = $arr->getFileName();
        $file = $helper->getFileName();
        if (! $routeFile || ! $arrFile || ! $file || ! is_file($routeFile) || ! is_file($arrFile) || ! is_file($file)
            || ! in_array(Syntax::digest($routeFile), ['28c0aaebb8256b96c4c91fde380781f451c2dadc50076623ad1035acbab81717', '8e2cca3fadcb0bb6e09cbc145a441c905fad1a62ffc261aa8aab3b7bcb885856'], true)
            || ! in_array(Syntax::digest($arrFile), ['9da6dc4a87f77d70a3cb5f341ff712954ef7490fb8b28a45504ac37e80e819ed', 'f7bed29371936e33832d8ee6cc0f1cc31b44c33b22480a9db07446cf179b7a03'], true)
            || ! in_array(Syntax::digest($file), ['03b76367adf5a10ede8753f5c97d1cc0e18a0b046f43866b3e91df2e4517285c', '0ab3c32b59702c826377fa2af8246cc11c803f7f69f86c41bfe84ab8fb86a8df'], true)) {
            return null;
        }

        Metadata::useFile($file);
        Metadata::useClass($arr);
        $identity = $root !== null && str_starts_with($file, $root.'/') ? ['project' => substr($file, strlen($root) + 1)] : ['external' => $file];

        return ['arr' => Definition::of($arr, $root), 'value' => $identity + ['start' => $helper->getStartLine(), 'end' => $helper->getEndLine()]];
    }
}
