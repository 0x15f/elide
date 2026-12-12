<?php

declare(strict_types=1);
require $argv[1] ?? dirname(__DIR__, 2).'/vendor/autoload.php';
use Elide\Compiler\PipelineCompiler;
use Elide\Generated\PipelinePlans;
use Elide\Support\Filesystem;
use Illuminate\Pipeline\Pipeline;
use Other\Stage;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

$parser = (new ParserFactory)->createForNewestSupportedVersion();
$printer = new Standard;
$nodes = $parser->parse(file_get_contents(__DIR__.'/instrument.php'));
$class = (new NodeFinder)->findFirst($nodes, fn (Node $n) => $n instanceof Node\Stmt\Class_ && $n->name === null);
$class->name = new Node\Identifier('DiagnosticVisitorUnderTest');
eval('use PhpParser\\Node; use PhpParser\\NodeFinder; use PhpParser\\NodeVisitorAbstract; use PhpParser\\ParserFactory; use PhpParser\\PrettyPrinter\\Standard; '.$printer->prettyPrint([$class]));
$root = sys_get_temp_dir().'/elide-installed-pipeline-instrument-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
try {
    file_put_contents($root.'/Stages.php', '<?php namespace App\\ElideProbe; class Stage {public function handle($value,$next){$GLOBALS["stageCalls"]++;return $next($value+1);}} namespace Other; class Stage {public function handle($value,$next){$GLOBALS["stageCalls"]++;return $next($value+1);}}');
    require $root.'/Stages.php';
    $compiled = (new PipelineCompiler)->compile([App\ElideProbe\Stage::class, Stage::class], $root, true);

    $actual = $parser->parse($compiled['files']['framework/Pipeline.php']);
    $injections = [];
    $visitor = new DiagnosticVisitorUnderTest('framework/Pipeline.php', $injections);
    $reflection = new ReflectionMethod($visitor, 'directPipelineBranch');
    $branches = (new NodeFinder)->find($actual, fn (Node $n) => $n instanceof Node\Stmt\If_ && $reflection->invoke($visitor, $n));
    if (count($branches) !== 2) {
        throw new RuntimeException('Expected actual compiler string and object direct branches, found '.count($branches));
    }
    $result = ['actual_direct_sites' => count($branches), 'negatives' => []];
    $clone = fn ($node) => (new NodeTraverser(new CloningVisitor))->traverse([$node])[0];
    foreach (['side_effect', 'else', 'changed_method', 'named_argument', 'by_reference', 'unpack', 'false_guard', 'missing_proof', 'changed_default'] as $kind) {
        $bad = $clone($branches[0]);
        if ($kind === 'side_effect') {
            $bad->stmts[] = new Node\Stmt\Expression(new Node\Expr\FuncCall(new Node\Name('unexpected')));
        }
        if ($kind === 'else') {
            $bad->else = new Node\Stmt\Else_(['stmts' => []]);
        }
        if ($kind === 'changed_method') {
            $bad->stmts[0]->expr->expr->name = new Node\Identifier('other');
        }
        if ($kind === 'named_argument') {
            $bad->stmts[0]->expr->expr->args[0]->name = new Node\Identifier('value');
        }
        if ($kind === 'by_reference') {
            $bad->stmts[0]->expr->expr->args[0]->byRef = true;
        }
        if ($kind === 'unpack') {
            $bad->stmts[0]->expr->expr->args[0]->unpack = true;
        }
        if ($kind === 'false_guard') {
            $bad->cond = new Node\Expr\ConstFetch(new Node\Name('true'));
        }
        if ($kind === 'missing_proof') {
            $bad->cond->right->arms[0]->body = new Node\Expr\ConstFetch(new Node\Name('true'));
        }
        if ($kind === 'changed_default') {
            $bad->cond->right->arms[2]->body = new Node\Expr\ConstFetch(new Node\Name('true'));
        }
        if ($reflection->invoke($visitor, $bad)) {
            throw new RuntimeException('Unexpected recognition:'.$kind);
        }
        $result['negatives'][$kind] = 'rejected';
    }
    foreach ($compiled['files'] as $path => $source) {
        if ($path === 'PipelinePlans.php') {
            eval(substr($source, 5));
        }
    }
    PipelinePlans::$accepted = [Pipeline::class => true, Illuminate\Routing\Pipeline::class => true, App\ElideProbe\Stage::class => true, Stage::class => true];
    $GLOBALS['__elide_integration_hits'] = [];
    $GLOBALS['stageCalls'] = 0;
    foreach ($branches as $index => $branch) {
        $branch = $clone($branch);
        $branch = (new NodeTraverser($visitor))->traverse([$branch])[0];
        $function = eval('return function($pipe,$passable,$stack,$parameters){'.$printer->prettyPrint([$branch]).'throw new \\RuntimeException("Branch did not execute");};');
        $function = $function->bindTo(new Pipeline, Pipeline::class);
        $value = $function(new App\ElideProbe\Stage, 3, fn ($v) => $v * 2, []);
        if ($value !== 8) {
            throw new RuntimeException('Changed direct result');
        }
        $value = $function(new Stage, 3, fn ($v) => $v * 2, []);
        if ($value !== 8) {
            throw new RuntimeException('Changed unrelated result');
        }
    }
    if ($GLOBALS['stageCalls'] !== 4 || ($GLOBALS['__elide_integration_hits']['pipeline:handle'] ?? 0) !== 2) {
        throw new RuntimeException('Counters must count exactly one eligible call per branch, never unrelated middleware');
    }
    $legacy = $parser->parse('<?php $value = true ? $pipe->handle($passable, $stack) : null;')[0]->expr->expr;
    $legacy = (new NodeTraverser($visitor))->traverse([$legacy])[0];
    $function = eval('return function($pipe,$passable,$stack){return '.$printer->prettyPrintExpr($legacy).';};');
    if ($function(new App\ElideProbe\Stage, 3, fn ($v) => $v * 2) !== 8 || ($GLOBALS['__elide_integration_hits']['pipeline:handle'] ?? 0) !== 3) {
        throw new RuntimeException('Legacy optimized arm lost counter');
    }
    $result['executions'] = ['stage_calls' => $GLOBALS['stageCalls'], 'eligible_hits' => $GLOBALS['__elide_integration_hits']['pipeline:handle']];
    echo 'PASS: actual direct/legacy pipeline diagnostic calls counted once, unrelated middleware excluded, nine altered selectors rejected.', PHP_EOL;
} finally {
    Filesystem::remove($root);
}
