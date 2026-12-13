<?php

declare(strict_types=1);

use Elide\Compiler\Compiler;
use Elide\Compiler\RawdogPass;
use Elide\Configuration;
use Elide\Runtime\Artifact;
use Illuminate\Database\Query\Expression;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

require $argv[1];
$root = $argv[2].'/fixture';
$previous = __DIR__.'/../rawdog-expression';
$certificate = json_decode(file_get_contents($previous.'/data/source-certificate.json'), true, flags: JSON_THROW_ON_ERROR);
if (function_exists('Rawdog\rawdog') || file_exists($root)
    || hash_file('sha256', (new ReflectionClass(Expression::class))->getFileName()) !== $certificate['expression_sha256']) {
    throw new RuntimeException('Use a fresh output and isolated dependencies without rawdog.');
}
mkdir($root.'/app', 0700, true);
mkdir($root.'/vendor', 0700, true);
file_put_contents($root.'/vendor/autoload.php', '<?php require_once '.var_export(realpath($argv[1]), true).'; '.<<<'CODE'
spl_autoload_register(static function (string $name): void {
    if ($name === 'ElideExpressionBenchmark\RawdogCase') {
        require __DIR__.'/../app/RawdogCase.php';
    }
});
CODE);
$template = str_replace('final class', "use function Rawdog\\rawdog as sql;\n\nfinal class", file_get_contents($previous.'/loop-template.txt'));
$operation = "(\$i & 1) ? sql('count(*)') : sql('sum(total)')";
$source = str_replace(['CLASSNAME', 'OPERATION'], ['ElideCase', $operation], $template);
file_put_contents($root.'/app/ElideCase.php', $source);
$original = str_replace('ElideCase', 'RawdogCase', $source);
file_put_contents($root.'/app/RawdogCase.php', $original);
(new Compiler)->run(new Configuration($root, passes: ['raw'], intrinsics: ['rawdog.inline']));
Artifact::verify($root.'/.elide');
$overlay = file_get_contents($root.'/.elide/source/app/ElideCase.php');
$parser = (new ParserFactory)->createForNewestSupportedVersion();
$method = static function (string $text) use ($parser): string {
    $node = (new NodeFinder)->findFirstInstanceOf($parser->parse($text), ClassMethod::class);

    return (new Standard)->prettyPrint([$node]);
};
if (substr_count($operation, 'sql(') !== 2
    || $method($overlay) !== $method(str_replace('sql(', 'new \\Illuminate\\Database\\Query\\Expression(', $source))) {
    throw new RuntimeException('Compiled loop differs from direct constructors.');
}
echo json_encode([
    'elide' => hash('sha256', $overlay),
    'rawdog' => hash('sha256', $original),
    'pass' => hash_file('sha256', (new ReflectionClass(RawdogPass::class))->getFileName()),
    'format' => Compiler::FORMAT,
], JSON_THROW_ON_ERROR);
