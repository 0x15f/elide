<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';
require_once __DIR__.'/support/php-child.php';

use Elide\Compiler\GeneratedSyntax;
use Elide\Compiler\ValidationStockHelpers;
use Elide\Compiler\ValidationSuccessRecipe;
use Elide\Compiler\ValidatorCompiler;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

if (($argv[1] ?? null) === '--helper') {
    $helper = $argv[2];
    $separator = strrpos($helper, '\\');
    eval('namespace '.substr($helper, 0, $separator).'; function '.substr($helper, $separator + 1).'(...$args) { return null; }');
    try {
        (new ValidatorCompiler)->compile(dirname(__DIR__), true);
    } catch (LogicException) {
        echo "rejected\n";
        exit;
    }
    throw new RuntimeException('Stock validation accepted an existing helper substitute: '.$helper);
}

if (! ValidationSuccessRecipe::supported()) {
    echo "SKIP: validation success recipe unsupported by installed SDK.\n";
    exit;
}

$root = dirname(__DIR__);
$guarded = (new ValidatorCompiler)->compile($root, false)['files']['framework/Validator.php'];
$stock = (new ValidatorCompiler)->compile($root, true)['files']['framework/Validator.php'];
$inventory = new class extends NodeVisitorAbstract
{
    public array $helpers = [];

    public function enterNode(Node $node): null
    {
        if ($node instanceof Node\Stmt\Foreach_ && $node->expr instanceof Node\Expr\Array_
            && $node->valueVar instanceof Node\Expr\Variable && in_array($node->valueVar->name, ['helper', '__elide_helper'], true)) {
            foreach ($node->expr->items as $item) {
                if ($item->value instanceof Node\Scalar\String_) {
                    $this->helpers[] = strtolower($item->value->value);
                }
            }
        }
        if ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name && $node->name->toString() === 'function_exists'
            && isset($node->args[0]) && $node->args[0]->value instanceof Node\Scalar\String_
            && str_starts_with(strtolower($node->args[0]->value->value), 'illuminate\\')) {
            $this->helpers[] = strtolower($node->args[0]->value->value);
        }

        return null;
    }
};
$parser = (new ParserFactory)->createForNewestSupportedVersion();
(new NodeTraverser($inventory))->traverse($parser->parse($guarded));
$helpers = array_values(array_unique($inventory->helpers));
if ($helpers === []) {
    echo "SKIP: validation recipe helper protocol unsupported by installed SDK.\n";
    exit;
}
if (! str_contains($guarded, 'private function __elide_builtinSuccess(') || ! str_contains($stock, 'private function __elide_builtinSuccess(')
    || ! str_contains($guarded, 'function_exists(') || str_contains($stock, 'function_exists(')) {
    throw new RuntimeException('Stock validation did not eliminate its namespace guards.');
}

foreach ($helpers as $helper) {
    $process = proc_open(testPhpChild(__FILE__, '--helper', $helper), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $output !== "rejected\n" || $error !== '') {
        throw new RuntimeException('Pre-existing helper rejection failed for '.$helper.': '.$error.$output);
    }
}

$printer = new Standard;
if (ValidationSuccessRecipe::supported()) {
    $method = ValidationSuccessRecipe::method($root);
    $before = $printer->prettyPrint([$method]);
    if ($printer->prettyPrint([ValidationStockHelpers::specialize($method, false)]) !== $before) {
        throw new RuntimeException('Default guarded recipe changed.');
    }
}

// A recipe-shaped loop with observable work is not an elidable helper guard.
foreach ([
    'if (\\function_exists($__elide_helper)) { $__elide_plain = false; break; } else { $GLOBALS["effect"] = true; }',
    'if (\\function_exists($__elide_helper)) { $GLOBALS["effect"] = true; $__elide_plain = false; break; }',
] as $body) {
    $method = GeneratedSyntax::method('public function setRules() { foreach (["Illuminate\\\\Support\\\\is_array"] as $__elide_helper) { '.$body.' } }');
    try {
        ValidationStockHelpers::specialize($method, true);
    } catch (LogicException) {
        continue;
    }
    throw new RuntimeException('Effectful helper loop was accepted for elision.');
}

echo 'PASS: stock validation elides namespace guards, rejects '.count($helpers)." existing helper substitutes, preserves default guarded recipes and rejects effectful loops.\n";
