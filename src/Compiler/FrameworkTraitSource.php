<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Source\Definition;
use Elide\Source\Syntax;
use LogicException;
use PhpParser\Node;
use PhpParser\NodeFinder;
use ReflectionClass;

/** Single pure trait only; insert source-preserving method prefixes and final-return guards. */
final class FrameworkTraitSource
{
    public static function render(ReflectionClass $trait, string $root, string $methodName, string $prefix, string $returnPrefix, ?string $returnVariable = 'result'): array
    {
        if (! $trait->isTrait()) {
            throw new LogicException('Framework trait source requires a trait.');
        }
        $file = $trait->getFileName();
        if (! is_string($file) || ! is_file($file)) {
            throw new LogicException('Framework trait source is unavailable.');
        }
        $nodes = Syntax::file($file);
        $namespace = null;
        foreach ($nodes as $node) {
            if ($node instanceof Node\Stmt\Namespace_ && $namespace === null) {
                $namespace = $node;
            } elseif ($node instanceof Node\Stmt\Declare_ && $node->stmts === null && count($node->declares) === 1
                && $node->declares[0]->key->toString() === 'strict_types'
                && $node->declares[0]->value instanceof Node\Scalar\Int_
                && in_array($node->declares[0]->value->value, [0, 1], true)) {
            } else {
                throw new LogicException('Framework trait requires one pure namespace.');
            }
        }
        if ($namespace === null) {
            throw new LogicException('Framework trait namespace is missing.');
        }
        $target = null;
        foreach ($namespace->stmts as $statement) {
            if ($statement instanceof Node\Stmt\Trait_ && $target === null
                && $statement->namespacedName->toString() === $trait->getName()) {
                $target = $statement;
            } elseif (! $statement instanceof Node\Stmt\Use_ && ! $statement instanceof Node\Stmt\GroupUse) {
                throw new LogicException('Framework trait file contains other executable declarations.');
            }
        }
        if ($target === null) {
            throw new LogicException('Framework trait target is missing.');
        }
        $method = $target->getMethod($methodName);
        $first = $method?->stmts[0] ?? null;
        $last = $method?->stmts[array_key_last($method->stmts ?? [])] ?? null;
        if ($first === null || $last === null || ($returnVariable === null
            ? $returnPrefix !== ''
            : ! $last instanceof Node\Stmt\Return_ || ! $last->expr instanceof Node\Expr\Variable || $last->expr->name !== $returnVariable)) {
            throw new LogicException('Framework trait final result return is unsupported.');
        }
        $traits = [];
        foreach ($target->stmts as $statement) {
            if ($statement instanceof Node\Stmt\TraitUse) {
                if ($statement->adaptations !== []) {
                    throw new LogicException('Framework trait aliases require native declaration.');
                }
                foreach ($statement->traits as $name) {
                    $traits[] = $name->toString();
                }
            }
        }
        $original = str_starts_with($file, $root.'/') ? ['project' => substr($file, strlen($root) + 1)] : ['external' => $file];
        $guard = '\\Elide\\Runtime\\FrameworkTraitOverlay::prepare('.var_export($trait->getName(), true).', '.var_export($original, true).', '.var_export($traits, true).', '.var_export(Definition::of($trait, $root), true).')';
        $single = static function (string $source): string {
            // Token-aware existing utility removes only optional whitespace/newlines.
            return MethodBodySource::singleLine($source);
        };
        $position = $target->getDocComment()?->getStartFilePos() ?? $target->getStartFilePos();
        $edits = [[$first->getStartFilePos(), 0, $single($prefix)], [$last->getStartFilePos(), 0, $single($returnPrefix)],
            [$position, 0, 'if ('.$single($guard).') { '], [$target->getEndFilePos() + 1, 0, ' }']];
        $finder = new NodeFinder;
        if ($finder->findFirst($nodes, static fn (Node $node) => $node instanceof Node\Expr\Include_ || $node instanceof Node\Expr\Eval_ || $node instanceof Node\Stmt\HaltCompiler || $node instanceof Node\Stmt\ClassLike && $node !== $target) !== null) {
            throw new LogicException('Framework trait contains unsupported executable source.');
        }
        foreach ($finder->find($nodes, static fn (Node $node) => $node instanceof Node\Scalar\MagicConst\File || $node instanceof Node\Scalar\MagicConst\Dir) as $magic) {
            $value = var_export($magic instanceof Node\Scalar\MagicConst\File ? $file : dirname($file), true);
            if (strpbrk($value, "\r\n") !== false) {
                throw new LogicException('Framework trait path cannot preserve source lines.');
            }
            $edits[] = [$magic->getStartFilePos(), $magic->getEndFilePos() - $magic->getStartFilePos() + 1, $value];
        }
        $source = file_get_contents($file);
        $lines = substr_count($source, "\n");
        usort($edits, static fn ($a, $b) => $b[0] <=> $a[0]);
        foreach ($edits as [$start, $length, $replacement]) {
            $source = substr_replace($source, $replacement, $start, $length);
        }
        if (substr_count($source, "\n") !== $lines) {
            throw new LogicException('Framework trait source coordinates changed.');
        }

        return ['source' => $source, 'original' => $original];
    }
}
