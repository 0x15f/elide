<?php

use Elide\Compiler\ValidationStockHelpers;
use Elide\Compiler\ValidationSuccessRecipe;
use Elide\Compiler\ValidatorCompiler;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

// Explicit stock-helper proof adaptation. Normal SDK compiler/verification is unchanged.
require $argv[1].'/vendor/autoload.php';
$root = $argv[2];
$proof = $argv[3];
$canonical = json_decode(file_get_contents($argv[4]), true, flags: JSON_THROW_ON_ERROR);
if ($canonical['helper_count'] !== 37 || $canonical['all_lowercase_fullname_literals'] !== true || count($canonical['helpers']) !== 37) {
    throw new RuntimeException('Canonical helper inventory missing');
}
$parser = (new ParserFactory)->createForNewestSupportedVersion();
$finder = new NodeFinder;
$printer = new Standard;
$findMethod = static function (string $source) use ($parser, $finder) {
    $method = $finder->findFirst($parser->parse($source), static fn ($node) => $node instanceof ClassMethod && $node->name->toString() === '__elide_builtinSuccess');
    if ($method === null) {
        throw new RuntimeException('Actual builtin success method missing');
    }

    return $method;
};
$inventory = static function ($method) use ($finder) {
    $loop = $finder->findFirst($method->stmts, static fn ($node) => $node instanceof Foreach_ && $node->valueVar instanceof Variable && $node->valueVar->name === 'helper');
    if ($loop === null) {
        return null;
    }
    if (! $loop->expr instanceof Array_ || count($loop->expr->items) !== 37) {
        throw new RuntimeException('Literal helper37 missing');
    }
    $helpers = [];
    foreach ($loop->expr->items as $item) {
        if (! $item?->value instanceof String_ || $item->value->value !== strtolower($item->value->value)) {
            throw new RuntimeException('Helper not lowercase literal');
        }
        $helpers[] = $item->value->value;
    }

    return $helpers;
};
$actualSource = file_get_contents($root.'/.elide-stock/framework/Validator.php');
$actual = $findMethod($actualSource);
$actualInventory = $inventory($actual);
if ($actualInventory !== null) {
    if ($actualInventory !== $canonical['helpers']) {
        throw new RuntimeException('Original helper37 inventory changed');
    }
    // Preserve original proof for a candidate that still emits its guarded loop.
    $argv = [$argv[0], $argv[1], $root];
    require __DIR__.'/helper-proof-original.php';

    return;
}
if (! ValidationSuccessRecipe::supported()) {
    throw new RuntimeException('Guarded recipe is not supported');
}
$guarded = ValidationSuccessRecipe::method($root);
$helpers = $inventory($guarded);
if ($helpers !== $canonical['helpers']) {
    throw new RuntimeException('Exact canonical ordered lowercase helper37 inventory changed');
}
foreach ($helpers as $helper) {
    if (function_exists($helper)) {
        throw new RuntimeException('Stock contract helper exists: '.$helper);
    }
}
$guardedSource = $printer->prettyPrint([$guarded]);
$specialized = ValidationStockHelpers::specialize($guarded, true);
$specializedSource = $printer->prettyPrint([$specialized]);
if ($inventory($specialized) !== null) {
    throw new RuntimeException('Stock specialization did not remove the verified loop');
}
// Run the installed normal compiler, including FrameworkClass stock qualification,
// rather than copying or approximating its AST transform here.
$normal = (new ValidatorCompiler)->compile($root, true);
$normalSource = $normal['files']['framework/Validator.php'] ?? throw new RuntimeException('Normal stock compiler fallback');
$normalMethod = $printer->prettyPrint([$findMethod($normalSource)]);
$actualMethod = $printer->prettyPrint([$actual]);
if ($normalMethod !== $actualMethod) {
    throw new RuntimeException('Actual stock method differs from normal installed compiler pipeline');
}
$files = ['guarded-recipe.php' => $guardedSource, 'specialized-recipe.php' => $specializedSource, 'normal-qualified-method.php' => $normalMethod, 'actual-generated-method.php' => $actualMethod];
$hashes = [];
foreach ($files as $name => $source) {
    file_put_contents($proof.'/'.$name, "<?php\nclass Proof {\n".$source."\n}\n");
    $hashes[$name] = hash_file('sha256', $proof.'/'.$name);
}
echo json_encode(['schema' => 2, 'proof_mode' => 'explicit-stock-specialization-equivalence', 'helper_count' => 37, 'all_lowercase_fullname_literals' => true, 'helpers' => $helpers, 'all_helpers_absent_live' => true, 'normal_stock_qualified_ast_equals_actual' => true, 'sources' => $hashes, 'generated_validator_sha256' => hash('sha256', $actualSource)], JSON_THROW_ON_ERROR), "\n";
