<?php

declare(strict_types=1);

$options = getopt('', ['autoload:', 'output:', 'rawdog:']);
foreach (['autoload', 'output', 'rawdog'] as $required) {
    if (! isset($options[$required])) {
        throw new RuntimeException('Missing required option: '.$required);
    }
}
require $options['autoload'];

use Elide\Compiler\Compiler;
use Elide\Compiler\RawExpressionPass;
use Elide\Configuration;
use Elide\Runtime\Artifact;
use Illuminate\Database\Query\Expression;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

$certificate = json_decode(file_get_contents(__DIR__.'/data/source-certificate.json'), true, flags: JSON_THROW_ON_ERROR);
$rawPass = (new ReflectionClass(RawExpressionPass::class))->getFileName();
$expression = new ReflectionClass(Expression::class);
if (hash_file('sha256', $rawPass) !== $certificate['raw_expression_pass_sha256']
    || hash_file('sha256', $expression->getFileName()) !== $certificate['expression_sha256']
    || hash_file('sha256', $options['rawdog']) !== $certificate['rawdog_sha256']) {
    throw new RuntimeException('Measured source identity differs; retain this as a separate experiment.');
}
$root = $options['output'].'/fixture';
if (file_exists($root)) {
    throw new RuntimeException('Retain prior fixture; output must be new.');
}
mkdir($root.'/app', 0700, true);
mkdir($root.'/vendor', 0700, true);
$autoload = '<?php require_once '.var_export(realpath($options['autoload']), true).'; '.<<<'CODE'
spl_autoload_register(static function (string $name): void {
    $prefix = 'ElideExpressionBenchmark\\';
    if (str_starts_with($name, $prefix)) {
        require __DIR__.'/../app/'.substr($name, strlen($prefix)).'.php';
    }
});
CODE;
file_put_contents($root.'/vendor/autoload.php', $autoload);
$template = file_get_contents(__DIR__.'/loop-template.txt');
$operations = ['ElideCase' => '\\Illuminate\\Support\\Facades\\DB::raw($value)', 'RawdogCase' => '\\Rawdog\\rawdog($value)', 'DirectCase' => 'new \\Illuminate\\Database\\Query\\Expression($value)'];
foreach ($operations as $name => $operation) {
    file_put_contents($root.'/app/'.$name.'.php', str_replace(['CLASSNAME', 'OPERATION'], [$name, $operation], $template));
}
(new Compiler)->run(new Configuration($root, passes: ['raw'], intrinsics: ['db.raw']));
Artifact::verify($root.'/.elide');
$parser = (new ParserFactory)->createForNewestSupportedVersion();
$finder = new NodeFinder;
$printer = new Standard;
$compiled = file_get_contents($root.'/.elide/source/app/ElideCase.php');
$direct = file_get_contents($root.'/app/DirectCase.php');
$compiledMethod = $finder->findFirstInstanceOf($parser->parse($compiled), Node\Stmt\ClassMethod::class);
$directMethod = $finder->findFirstInstanceOf($parser->parse($direct), Node\Stmt\ClassMethod::class);
if ($printer->prettyPrint([$compiledMethod]) !== $printer->prettyPrint([$directMethod])) {
    throw new RuntimeException('Compiled checked loop differs from the direct-constructor reference.');
}
$hashes = [];
foreach (['app/ElideCase.php', 'app/RawdogCase.php', 'app/DirectCase.php', '.elide/source/app/ElideCase.php'] as $file) {
    $hashes[$file] = hash_file('sha256', $root.'/'.$file);
    if ($hashes[$file] !== $certificate['files'][$file]) {
        throw new RuntimeException('Authored fixture/generated source differs: '.$file);
    }
}
echo json_encode(['status' => 'SOURCE-CHECK-PASS', 'compiler_version' => Compiler::VERSION, 'compiler_format' => Compiler::FORMAT, 'compiled_method_ast_identical_to_direct' => true, 'raw_expression_pass_sha256' => hash_file('sha256', $rawPass), 'expression_sha256' => hash_file('sha256', $expression->getFileName()), 'rawdog_sha256' => hash_file('sha256', $options['rawdog']), 'source_hashes' => $hashes], JSON_THROW_ON_ERROR), "\n";
