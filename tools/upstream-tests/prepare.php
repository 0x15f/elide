<?php

declare(strict_types=1);
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Project;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

// Compile in its own process: the compiler necessarily reflects native SDK classes.
[$script, $upstream, $artifact] = $argv + [null, null, null];
if ($upstream === null || $artifact === null || ! is_file($upstream.'/vendor/autoload.php')) {
    throw new RuntimeException('Usage: php prepare.php UPSTREAM_ROOT ARTIFACT_ROOT');
}
$upstream = realpath($upstream);
if (! is_dir($artifact) && ! mkdir($artifact, 0700, true)) {
    throw new RuntimeException('Cannot create isolated artifact project.');
}
$artifact = realpath($artifact);
if ($artifact === $upstream || is_file($artifact.'/.elide/manifest.json')) {
    throw new RuntimeException('Use a fresh artifact directory separate from upstream.');
}
require $upstream.'/vendor/autoload.php';
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Elide\\')) {
        require dirname(__DIR__, 2).'/src/'.str_replace('\\', '/', substr($class, 6)).'.php';
    }
}, true, true);
mkdir($artifact.'/app');
mkdir($artifact.'/vendor');
file_put_contents($artifact.'/vendor/autoload.php', '<?php return require '.var_export($upstream.'/vendor/autoload.php', true).';');
$config = new Configuration($artifact, passes: ['container', 'facades', 'pipelines', 'validators', 'routes', 'config', 'events', 'jobs']);
Project::load($config, false);
$manifest = (new Compiler)->run($config);
// Instrument only the isolated generated copies, preserving production sources.
$instrumentation = [];
$instrument = getenv('ELIDE_UPSTREAM_INSTRUMENT') !== '0';
foreach ($manifest['framework_overlays'] as $class => $entry) {
    if (! $instrument) {
        continue;
    }
    $path = $artifact.'/.elide/'.$entry['file'];
    if (isset($instrumentation[$entry['file']])) {
        continue;
    }
    $originalHash = hash_file('sha256', $path);
    $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse(file_get_contents($path));
    $visitor = new class($class) extends NodeVisitorAbstract
    {
        private array $scope = [];

        public function __construct(private string $class) {}

        private function hit(string $key): Expression
        {
            $slot = new ArrayDimFetch(
                new ArrayDimFetch(new Variable('GLOBALS'), new String_('__elide_upstream_hits')),
                new String_($key));

            return new Expression(new Assign($slot,
                new Plus(new Coalesce(clone $slot, new Int_(0)), new Int_(1))));
        }

        public function enterNode(Node $node)
        {
            if ($node instanceof ClassMethod) {
                $this->scope[] = $node->name->toString();
                if ($node->stmts !== null) {
                    array_unshift($node->stmts, $this->hit($this->class.'::'.$node->name.'#entry'));
                }
            } elseif ($node instanceof FunctionLike) {
                $this->scope[] = null;
            }
        }

        public function leaveNode(Node $node)
        {
            if ($node instanceof FunctionLike) {
                array_pop($this->scope);
            }
            $method = end($this->scope);
            if ($node instanceof Return_ && is_string($method) && str_starts_with($method, '__elide')) {
                $value = $node->expr instanceof ConstFetch ? strtolower($node->expr->name->toString()) : ($node->expr === null ? 'void' : 'dynamic');

                return [$this->hit($this->class.'::'.$method.'#return_'.$value), $node];
            }

            return null;
        }
    };
    $traverser = new NodeTraverser($visitor);
    file_put_contents($path, (new Standard)->prettyPrintFile($traverser->traverse($nodes))."\n");
    $manifest['artifacts'][$entry['file']] = hash_file('sha256', $path);
    $instrumentation[$entry['file']] = ['original_sha256' => $originalHash, 'instrumented_sha256' => hash_file('sha256', $path)];
}
if ($instrument) {
    file_put_contents($artifact.'/.elide/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
}
file_put_contents($artifact.'/compile-evidence.json', json_encode([
    'instrumentation_mode' => $instrument ? 'test-only-generated-method-counters' : 'none-production-overlay',
    'instrumentation' => $instrumentation,
    'php' => PHP_VERSION,
    'upstream_root' => $upstream,
    'artifact_root' => $artifact,
    'passes' => $manifest['passes'],
    'intrinsics' => $manifest['intrinsics'],
    'framework_overlays' => $manifest['framework_overlays'],
    'diagnostics' => $manifest['diagnostics'],
    'manifest_sha256' => hash_file('sha256', $artifact.'/.elide/manifest.json'),
    'coverage_limit' => 'Upstream tests do not substitute Elide Generated Container/Application subclasses, so constructor-specialization plans are not exercised. Illuminate Container callback overlays may execute; reflection and method counters report these separately.',
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
echo $artifact.'/compile-evidence.json'."\n";
