<?php

declare(strict_types=1);

namespace Elide\Compiler;

use LogicException;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;

/** Keep parameter arrays only where native reference/unpacking semantics require them. */
final class PipelineDirectArguments
{
    public static function supports(Node\Stmt\ClassMethod $carry): bool
    {
        return NativeMethod::matches($carry, <<<'SOURCE'
    protected function carry()
    {
        return function ($stack, $pipe) {
            return function ($passable) use ($stack, $pipe) {
                try {
                    if (is_callable($pipe)) {
                        // If the pipe is a callable, then we will call it directly, but otherwise we
                        // will resolve the pipes out of the dependency container and call it with
                        // the appropriate method and arguments, returning the results back out.
                        return $pipe($passable, $stack);
                    } elseif (! is_object($pipe)) {
                        [$name, $parameters] = $this->parsePipeString($pipe);

                        // If the pipe is a string we will parse the string and resolve the class out
                        // of the dependency injection container. We can then build a callable and
                        // execute the pipe function giving in the parameters that are required.
                        $pipe = $this->getContainer()->make($name);

                        $parameters = array_merge([$passable, $stack], $parameters);
                    } else {
                        // If the pipe is already an object we'll just make a callable and pass it to
                        // the pipe as-is. There is no need to do any extra parsing and formatting
                        // since the object we're given was already a fully instantiated object.
                        $parameters = [$passable, $stack];
                    }

                    $carry = method_exists($pipe, $this->method)
                        ? $pipe->{$this->method}(...$parameters)
                        : $pipe(...$parameters);

                    return $this->handleCarry($carry);
                } catch (\Throwable $e) {
                    return $this->handleException($passable, $e);
                }
            };
        };
    }

SOURCE);
    }

    public static function specialize(Node\Stmt\Class_ $pipeline, string $guard): void
    {
        $carry = $pipeline->getMethod('carry');
        if ($carry === null || $carry->stmts === null) {
            throw new LogicException('Direct pipeline arguments require native carry.');
        }
        $printer = new Standard;
        $merge = GeneratedSyntax::method('public function call() { $parameters = array_merge([$passable, $stack], $parameters); }')->stmts[0];
        $array = GeneratedSyntax::method('public function call() { $parameters = [$passable, $stack]; }')->stmts[0];
        $empty = GeneratedSyntax::method('public function call() { if ($parameters === [] && ('.$guard.')) { $GLOBALS["ELIDE_PRIVATE_DIRECT_PIPE_HITS"] = ($GLOBALS["ELIDE_PRIVATE_DIRECT_PIPE_HITS"] ?? 0) + 1; $carry = $pipe->handle($passable, $stack); return $this->handleCarry($carry); } }')->stmts[0];
        $object = GeneratedSyntax::method('public function call() { if ('.$guard.') { $GLOBALS["ELIDE_PRIVATE_DIRECT_PIPE_HITS"] = ($GLOBALS["ELIDE_PRIVATE_DIRECT_PIPE_HITS"] ?? 0) + 1; $carry = $pipe->handle($passable, $stack); return $this->handleCarry($carry); } }')->stmts[0];
        if (! $merge instanceof Node\Stmt\Expression || ! $array instanceof Node\Stmt\Expression) {
            throw new LogicException('Direct parameter templates are invalid.');
        }
        $count = 0;
        $statements = (new NodeTraverser(new class($printer, $printer->prettyPrintExpr($merge->expr), $printer->prettyPrintExpr($array->expr), $empty, $object, $count) extends NodeVisitorAbstract
        {
            public function __construct(private Standard $printer, private string $merge, private string $array, private Node $empty, private Node $object, private int &$count) {}

            public function leaveNode(Node $node): ?array
            {
                if (! $node instanceof Node\Stmt\Expression) {
                    return null;
                }
                $source = $this->printer->prettyPrintExpr($node->expr);
                if ($source === $this->merge || $source === $this->array) {
                    $this->count++;

                    return [$source === $this->merge ? $this->empty : $this->object, $node];
                }

                return null;
            }
        }))->traverse($carry->stmts);
        if ($count !== 2) {
            throw new LogicException('Direct pipeline arguments require two native parameter-pack sites.');
        }
        $carry->stmts = [];
        foreach ($statements as $statement) {
            if (! $statement instanceof Node\Stmt) {
                throw new LogicException('Direct pipeline argument packing contains a non-statement.');
            }
            $carry->stmts[] = $statement;
        }
    }
}
