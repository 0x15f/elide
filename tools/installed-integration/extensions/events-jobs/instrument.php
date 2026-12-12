<?php

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: instrument.php APP_ROOT');
require $root.'/vendor/autoload.php';
$directory = $root.'/.elide-ej-diagnostic';
$manifestFile = $directory.'/manifest.json';
$original = file_get_contents($manifestFile);
$manifest = json_decode($original, true, flags: JSON_THROW_ON_ERROR);
if (in_array('release.immutable', $manifest['intrinsics'] ?? [], true)) {
    throw new RuntimeException('Diagnostic only; immutable forbidden');
}
file_put_contents($directory.'.original-manifest.json', $original);
$report = ['original_manifest_sha256' => hash('sha256', $original), 'injections' => [], 'files' => []];
$parser = (new ParserFactory)->createForNewestSupportedVersion();
foreach (['framework/Dispatcher.php', 'framework/BusDispatcher.php'] as $relative) {
    $path = $directory.'/'.$relative;
    $before = hash_file('sha256', $path);
    if (($manifest['artifacts'][$relative] ?? null) !== $before) {
        throw new RuntimeException('Original artifact mismatch');
    }
    $visitor = new class($relative, $report['injections']) extends NodeVisitorAbstract
    {
        private array $methods = [];

        public function __construct(private string $file, private array &$injections) {}

        public function enterNode(Node $node): null
        {
            if ($node instanceof Node\Stmt\ClassMethod) {
                $this->methods[] = $node->name->toString();
            }

            return null;
        }

        private function wrap(Node\Expr $expr, string $key, string $variable): Node\Expr
        {
            $this->injections[$key] = ($this->injections[$key] ?? 0) + 1;
            $slot = new Node\Expr\ArrayDimFetch(new Node\Expr\ArrayDimFetch(new Node\Expr\Variable('GLOBALS'), new Node\Scalar\String_('ej_hits')), new Node\Scalar\String_($key));
            $tick = new Node\Expr\Assign($slot, new Node\Expr\BinaryOp\Plus(new Node\Expr\BinaryOp\Coalesce(clone $slot, new Node\Scalar\Int_(0)), new Node\Scalar\Int_(1)));
            $value = new Node\Expr\Variable($variable);
            if ($variable === 'command') {
                $value = new Node\Expr\FuncCall(new Node\Name\FullyQualified('get_debug_type'), [new Node\Arg($value)]);
            }
            $eligible = new Node\Expr\FuncCall(new Node\Name\FullyQualified('str_starts_with'), [new Node\Arg($value), new Node\Arg(new Node\Scalar\String_('App\\ElideEventsJobs\\'))]);

            return new Node\Expr\Ternary($eligible, new Node\Expr\Ternary($tick, $expr, clone $expr), clone $expr);
        }

        public function leaveNode(Node $node): ?Node
        {
            if ($node instanceof Node\Stmt\ClassMethod) {
                array_pop($this->methods);

                return null;
            }
            $method = end($this->methods);
            if ($this->file === 'framework/Dispatcher.php'
                && $method === 'addInterfaceListeners'
                && $node instanceof Node\Expr\AssignOp\Coalesce
                && $node->var instanceof Node\Expr\ArrayDimFetch
                && $node->var->var instanceof Node\Expr\Variable
                && $node->var->var->name === '__elideInterfaces'
                && $node->var->dim instanceof Node\Expr\Variable
                && $node->var->dim->name === 'eventName'
                && $node->expr instanceof Node\Expr\FuncCall
                && $node->expr->name instanceof Node\Name
                && $node->expr->name->toString() === 'class_implements') {
                return $this->wrap($node, 'events:interfaces', 'eventName');
            }
            if ($this->file === 'framework/Dispatcher.php'
                && $method === 'handlerShouldBeQueued'
                && $node instanceof Node\Expr\FuncCall
                && $node->name instanceof Node\Name
                && $node->name->toString() === 'is_subclass_of'
                && count($node->args) === 3
                && $node->args[0]->value instanceof Node\Expr\Variable
                && $node->args[0]->value->name === 'class'
                && $node->args[1]->value instanceof Node\Expr\ClassConstFetch
                && $node->args[1]->value->class instanceof Node\Name
                && $node->args[1]->value->class->toString() === 'Illuminate\\Contracts\\Queue\\ShouldQueue'
                && $node->args[2]->value instanceof Node\Expr\ConstFetch
                && $node->args[2]->value->name->toString() === 'true') {
                return $this->wrap($node, 'events:queue-policy', 'class');
            }
            if ($this->file === 'framework/BusDispatcher.php'
                && $method === 'dispatchNow'
                && $node instanceof Node\Expr\ArrayDimFetch
                && $node->var instanceof Node\Expr\ClassConstFetch
                && $node->var->class instanceof Node\Name
                && $node->var->class->toString() === 'Elide\\Generated\\BusPlans'
                && $node->var->name instanceof Node\Identifier
                && $node->var->name->toString() === 'TRAITS'
                && $node->dim instanceof Node\Scalar\String_
                && $node->dim->value === 'App\\ElideEventsJobs\\Work') {
                return $this->wrap($node, 'jobs:traits', 'command');
            }

            return null;
        }
    };
    $nodes = (new NodeTraverser($visitor))->traverse($parser->parse(file_get_contents($path)));
    file_put_contents($path, (new Standard)->prettyPrintFile($nodes)."\n");
    $after = hash_file('sha256', $path);
    $manifest['artifacts'][$relative] = $after;
    $report['files'][$relative] = ['original' => $before, 'diagnostic' => $after];
}
foreach (['events:interfaces', 'events:queue-policy', 'jobs:traits'] as $key) {
    if (($report['injections'][$key] ?? 0) !== 1) {
        throw new RuntimeException('Required actual branch selector missing/ambiguous: '.$key);
    }
}
file_put_contents($manifestFile, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
$report['diagnostic_manifest_sha256'] = hash_file('sha256', $manifestFile);
echo json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
