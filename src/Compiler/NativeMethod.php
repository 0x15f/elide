<?php

declare(strict_types=1);

namespace Elide\Compiler;

use LogicException;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;
use ReflectionMethod;

/** Exact installed SDK method recipes; comments and source coordinates are not protocol. */
final class NativeMethod
{
    public static function read(string $class, string $name): Node\Stmt\ClassMethod
    {
        $reflection = new ReflectionMethod($class, $name);
        // A renamed trait method can share its reflected lines with an unrelated SDK recipe.
        $source = DefaultExpression::method($reflection);
        if ($source->name->toString() !== $reflection->getName()
            || $source->getStartLine() !== $reflection->getStartLine()
            || $source->getEndLine() !== $reflection->getEndLine()) {
            throw new LogicException('Native method source is ambiguous.');
        }
        $node = (new NodeTraverser(new CloningVisitor))->traverse([$source])[0];
        if (! $node instanceof Node\Stmt\ClassMethod) {
            throw new LogicException('Native method source is invalid.');
        }

        return $node;
    }

    public static function matches(Node\Stmt\ClassMethod $method, string ...$templates): bool
    {
        foreach ($templates as $template) {
            if (self::canonical($method) === self::canonical(GeneratedSyntax::method($template))) {
                return true;
            }
        }

        return false;
    }

    private static function canonical(Node $node): string
    {
        $nodes = (new NodeTraverser(new CloningVisitor, new class extends NodeVisitorAbstract
        {
            public function enterNode(Node $node): null
            {
                $node->setAttribute('comments', []);

                return null;
            }
        }))->traverse([$node]);

        return (new Standard)->prettyPrint($nodes);
    }
}
