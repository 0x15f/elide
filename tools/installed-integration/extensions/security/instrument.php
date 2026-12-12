<?php

declare(strict_types=1);
use Elide\Runtime\Artifact;
use PhpParser\Node;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('APP_ROOT required');
require $root.'/vendor/autoload.php';
$dir = $root.'/.elide-compat-instrumented';
$path = $dir.'/ControllerDispatcher.php';
$manifestFile = $dir.'/manifest.json';
$originalManifest = file_get_contents($manifestFile);
$manifest = json_decode($originalManifest, true, 512, JSON_THROW_ON_ERROR);
$originalFileSha256 = hash_file('sha256', $path);
if (in_array('release.immutable', $manifest['intrinsics'] ?? [], true) || ($manifest['artifacts']['ControllerDispatcher.php'] ?? null) !== hash_file('sha256', $path)) {
    throw new RuntimeException('Diagnostic input invalid');
}
$parser = (new ParserFactory)->createForNewestSupportedVersion();
$printer = new Standard;
$nodes = $parser->parse(file_get_contents($path));
$original = $printer->prettyPrintFile($nodes);
$injections = [];
$tick = static function (string $key) use ($parser) {
    $node = $parser->parse('<?php $GLOBALS["compat_hits"]["'.$key.'"] = ($GLOBALS["compat_hits"]["'.$key.'"] ?? 0) + 1;')[0];
    $node->setAttribute('compat_tick', true);

    return $node;
};
$finder = new NodeFinder;
foreach ($finder->findInstanceOf($nodes, ClassMethod::class) as $method) {
    if ($method->name->toString() !== 'resolveClassMethodDependencies') {
        continue;
    }
    foreach ($finder->findInstanceOf($method->stmts, Case_::class) as $case) {
        if (! $case->cond instanceof String_) {
            continue;
        }
        foreach (['secure', 'submit', 'attributed'] as $action) {
            if ($case->cond->value !== 'App\\ElideCompat\\CompatController::'.$action) {
                continue;
            }
            foreach ($case->stmts as $i => $statement) {
                if (! $statement instanceof Return_) {
                    continue;
                }
                $key = 'controller:'.$action;
                array_splice($case->stmts, $i, 0, [$tick($key)]);
                $injections[$key] = ($injections[$key] ?? 0) + 1;
                break;
            }
        }
    }
    $last = count($method->stmts) - 1;
    if (! ($method->stmts[$last] ?? null) instanceof Return_) {
        throw new RuntimeException('No final native fallback');
    }
    $guard = $parser->parse('<?php if ($instance::class === "App\\\\ElideCompat\\\\RuntimeAction") {}')[0];
    $guard->stmts = [$tick('controller:fallback')];
    $guard->setAttribute('compat_tick', true);
    array_splice($method->stmts, $last, 0, [$guard]);
    $injections['controller:fallback'] = 1;
}
foreach (['controller:secure', 'controller:submit', 'controller:attributed', 'controller:fallback'] as $key) {
    if (($injections[$key] ?? 0) !== 1) {
        throw new RuntimeException('Missing/ambiguous selector '.$key);
    }
}
$instrumented = $printer->prettyPrintFile($nodes);
$traverser = new NodeTraverser(new class extends NodeVisitorAbstract
{
    public function leaveNode(Node $node)
    {
        if ($node->getAttribute('compat_tick')) {
            return NodeTraverser::REMOVE_NODE;
        }

        return null;
    }
}
);
$clean = $printer->prettyPrintFile($traverser->traverse($nodes));
if ($clean !== $original) {
    throw new RuntimeException('Counter removal changes AST');
}
file_put_contents($path, $instrumented);
$manifest['artifacts']['ControllerDispatcher.php'] = hash('sha256', $instrumented);
file_put_contents($manifestFile, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
Artifact::verify($dir, autoloadFramework: false);
echo json_encode(['diagnostic_only' => true, 'artifact' => $dir, 'original_manifest_sha256' => hash('sha256', $originalManifest), 'derived_manifest_sha256' => hash_file('sha256', $manifestFile), 'original_file_sha256' => $originalFileSha256, 'derived_file_sha256' => hash_file('sha256', $path), 'file' => 'ControllerDispatcher.php', 'counter_removed_ast_exact' => true, 'normal_verification' => true, 'selectors' => $injections], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),PHP_EOL;
