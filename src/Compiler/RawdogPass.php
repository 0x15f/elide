<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Diagnostic;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;

/** Explicit v0.1.0 value contract. Never introduce a runtime helper dependency. */
final class RawdogPass extends NodeVisitorAbstract
{
    private const FUNCTION_NAME = 'Rawdog\\rawdog';

    private const SOURCE_SHA256 = '94e84e9fd12239c96e6ac63539f7f096aaf733253097cdcdcac42c90aeae89aa';

    private const BRIDGE_SHA256 = '08b9d948210d863bf9adf0a245efa6e6c594ea2decfc1f5e7cf228dca96de24d';

    public array $diagnostics = [];

    public function __construct(private readonly string $file) {}

    public function leaveNode(Node $node): ?Node
    {
        if (! $node instanceof Node\Expr\FuncCall || ! $node->name instanceof Node\Name\FullyQualified
            || strcasecmp($node->name->toString(), self::FUNCTION_NAME) !== 0) {
            return null;
        }

        if (! CallSyntax::ordinary($node) || count($node->args) !== 1 || $node->args[0]->unpack
            || $node->args[0]->byRef || $node->args[0]->name !== null || ($node->getAttribute('elideReferenceSensitive', false) && ! $node->getAttribute('elideOrdinaryArgument', false))
            || ! self::literal($node->args[0]->value) || ! self::compatible()) {
            $this->diagnostics[] = new Diagnostic('raw', 'fallback', self::FUNCTION_NAME,
                'Keep the helper for unverified definitions, callable or reference-sensitive uses, and nonliteral arguments.', $this->file, $node->getStartLine());

            return null;
        }

        $this->diagnostics[] = new Diagnostic('raw', 'compiled', self::FUNCTION_NAME,
            'Opted into the rawdog 0.1.0 single-value Expression contract.', $this->file, $node->getStartLine());

        return new Node\Expr\New_(new Node\Name\FullyQualified('Illuminate\\Database\\Query\\Expression'), $node->args, $node->getAttributes());
    }

    // Even a variable read can warn or change during Expression autoload.
    private static function literal(Node\Expr $value): bool
    {
        return $value instanceof Node\Scalar\String_ || $value instanceof Node\Scalar\Int_
            || $value instanceof Node\Scalar\Float_;
    }

    private static function compatible(): bool
    {
        if (function_exists('Rawdog\\func_num_args') || ! function_exists('func_num_args')
            || ! (new \ReflectionFunction('func_num_args'))->isInternal()) {
            return false;
        }
        if (! function_exists(self::FUNCTION_NAME)) {
            return true;
        }

        $file = (new \ReflectionFunction(self::FUNCTION_NAME))->getFileName();

        return $file !== false && is_file($file) && in_array(hash_file('sha256', $file), [self::SOURCE_SHA256, self::BRIDGE_SHA256], true);
    }
}
