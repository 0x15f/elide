<?php

declare(strict_types=1);

namespace Elide\Compiler;

use LogicException;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;

/** A live bound() override is safe when the installed protocol calls it only for defaults. */
final class ClassResolutionPolicy
{
    public static function boundOnlyForDefaults(): bool
    {
        try {
            $method = NativeMethod::read('Illuminate\\Container\\Container', 'resolveClass');
        } catch (LogicException|\ReflectionException) {
            return false;
        }
        if ($method->name->toString() !== 'resolveClass' || $method->stmts === null) {
            return false;
        }
        if (! $method->isProtected() || $method->isStatic() || $method->byRef || $method->attrGroups !== [] || $method->returnType !== null || ! in_array(count($method->params), [1, 2], true)) {
            return false;
        }
        foreach ($method->params as $position => $parameter) {
            if ($parameter->byRef || $parameter->variadic || $parameter->attrGroups !== [] || ! $parameter->var instanceof Node\Expr\Variable || $parameter->var->name !== ($position === 0 ? 'parameter' : 'className')) {
                return false;
            }
            if ($position === 0 && (! $parameter->type instanceof Node\Name\FullyQualified || $parameter->type->toString() !== 'ReflectionParameter' || $parameter->default !== null)) {
                return false;
            }
            if ($position === 1 && (! $parameter->type instanceof Node\NullableType || ! $parameter->type->type instanceof Node\Identifier || $parameter->type->type->toLowerString() !== 'string' || ! $parameter->default instanceof Node\Expr\ConstFetch || strtolower($parameter->default->name->toString()) !== 'null')) {
                return false;
            }
        }
        $template = <<<'SOURCE'
protected function resolveClass() {
    $className ??= \Illuminate\Container\Util::getParameterClassName($parameter);
    if ($parameter->isDefaultValueAvailable() && ! $this->bound($className) && $this->findInContextualBindings($className) === null) {
        return $parameter->getDefaultValue();
    }
    try { return $parameter->isVariadic() ? $this->resolveVariadicClass($parameter) : $this->make($className); }
    catch (\Illuminate\Contracts\Container\BindingResolutionException $e) {
        if ($parameter->isVariadic()) { array_pop($this->with); return []; }
        throw $e;
    }
}
SOURCE;
        $actual = self::canonical($method->stmts);
        foreach ([$template, str_replace('$className ??=', '$className =', $template)] as $source) {
            foreach ([$source, str_replace(' && $this->findInContextualBindings($className) === null', '', $source)] as $variant) {
                if ($actual === self::canonical(GeneratedSyntax::method($variant)->stmts ?? [])) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function canonical(array $nodes): string
    {
        $copy = (new NodeTraverser(new CloningVisitor, new class extends NodeVisitorAbstract
        {
            public function enterNode(Node $node): null
            {
                $node->setAttribute('comments', []);

                return null;
            }
        }))->traverse($nodes);

        return (new Standard)->prettyPrint($copy);
    }
}
