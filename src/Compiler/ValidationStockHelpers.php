<?php

declare(strict_types=1);

namespace Elide\Compiler;

use LogicException;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;

/** Omit recipe helper checks only under the process-lifetime stock contract. */
final class ValidationStockHelpers
{
    public static function specialize(Node\Stmt\ClassMethod $method, bool $stockHelpers): Node\Stmt\ClassMethod
    {
        if (! $stockHelpers) {
            return $method;
        }
        if (! in_array($method->name->toString(), ['__elide_builtinSuccess', 'setRules', 'addRules', 'replacePlaceholders', 'parseData', 'validated'], true)) {
            throw new LogicException('Validation stock helper recipe is unsupported.');
        }
        (new NodeTraverser(new class($method->name->toString()) extends NodeVisitorAbstract
        {
            public function __construct(private string $recipe) {}

            public function leaveNode(Node $node): Node|int|null
            {
                if ($node instanceof Node\Stmt\Foreach_
                    && $node->expr instanceof Node\Expr\Array_
                    && $node->valueVar instanceof Node\Expr\Variable
                    && in_array($node->valueVar->name, ['helper', '__elide_helper'], true)
                    && count($node->stmts) === 1 && $node->stmts[0] instanceof Node\Stmt\If_) {
                    $condition = $node->stmts[0]->cond;
                    if ($condition instanceof Node\Expr\FuncCall && $condition->name instanceof Node\Name
                        && $condition->name->toString() === 'function_exists' && count($condition->args) === 1
                        && $condition->args[0]->value instanceof Node\Expr\Variable
                        && $condition->args[0]->value->name === $node->valueVar->name) {
                        $branch = $node->stmts[0];
                        $body = (new Standard)->prettyPrint($branch->stmts);
                        $expected = [
                            'return false;',
                            '$__elide_plain = false;'."\n".'break;',
                            '$__elide_arrays = false;'."\n".'break;',
                        ];
                        if ($node->keyVar !== null || $node->byRef || $branch->else !== null || $branch->elseifs !== []
                            || ! in_array($body, $expected, true)) {
                            throw new LogicException('Validation stock helper fallback shape is unsupported.');
                        }
                        foreach ($node->expr->items as $index => $item) {
                            if (! $item->value instanceof Node\Scalar\String_
                                || ($item->key !== null && (! $item->key instanceof Node\Scalar\Int_ || $item->key->value !== $index)) || $item->byRef || $item->unpack
                                || ! str_starts_with(strtolower($item->value->value), 'illuminate\\')) {
                                throw new LogicException('Validation stock helper inventory is unsupported.');
                            }
                            self::reject($item->value->value);
                        }

                        return NodeTraverser::REMOVE_NODE;
                    }
                }
                if ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name
                    && $node->name->toString() === 'function_exists' && count($node->args) === 1
                    && $node->args[0]->value instanceof Node\Scalar\String_
                    && str_starts_with(strtolower($node->args[0]->value->value), 'illuminate\\')) {
                    if (! in_array($this->recipe, ['replacePlaceholders', 'parseData'], true) || ! in_array($node->args[0]->value->value,
                        ['Illuminate\\Validation\\str_replace', 'Illuminate\\Validation\\is_array'], true)) {
                        throw new LogicException('Validation stock helper literal guard is unsupported.');
                    }
                    self::reject($node->args[0]->value->value);

                    return new Node\Expr\ConstFetch(new Node\Name('false'));
                }

                return null;
            }

            private static function reject(string $helper): void
            {
                if (function_exists($helper)) {
                    throw new LogicException('Validation stock helper contract rejects existing namespace substitutes: '.$helper);
                }
            }
        }))->traverse([$method]);

        return $method;
    }
}
