<?php
require __DIR__.'/frozen/vendor/autoload.php';
$root = trim(file_get_contents(__DIR__.'/prepared-fixture.txt'));
$file = $root.'/.elide-stock/framework/Validator.php';
$nodes = (new PhpParser\ParserFactory)->createForNewestSupportedVersion()->parse(file_get_contents($file));
$finder = new PhpParser\NodeFinder;
$method = $finder->findFirst($nodes, static fn ($node) => $node instanceof PhpParser\Node\Stmt\ClassMethod && $node->name->toString() === '__elide_builtinSuccess');
$loop = $finder->findFirst($method->stmts, static fn ($node) => $node instanceof PhpParser\Node\Stmt\Foreach_ && $node->valueVar instanceof PhpParser\Node\Expr\Variable && $node->valueVar->name === 'helper');
if (!$loop?->expr instanceof PhpParser\Node\Expr\Array_ || count($loop->expr->items) !== 37) { throw new RuntimeException('Literal helper37 missing'); }
$helpers = [];
foreach ($loop->expr->items as $item) {
    if (!$item?->value instanceof PhpParser\Node\Scalar\String_ || $item->value->value !== strtolower($item->value->value)) { throw new RuntimeException('Helper not lowercase literal'); }
    $helpers[] = $item->value->value;
}
echo json_encode(['helper_count'=>count($helpers),'all_lowercase_fullname_literals'=>true,'helpers'=>$helpers,'generated_validator_sha256'=>hash_file('sha256',$file)], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR), "\n";
