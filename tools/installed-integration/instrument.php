<?php

declare(strict_types=1);

// PRIVATE, UNEXECUTED CANDIDATE. Test-only counters; never performance evidence.
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

[$script, $root, $directory] = $argv + [null, null, null];
if ($root === null || $directory === null || ! is_file($root.'/vendor/autoload.php')) {
    throw new RuntimeException('Usage: instrument.php APP_ROOT DIAGNOSTIC_ARTIFACT_DIRECTORY');
}
$root = realpath($root);
$directory = realpath(str_starts_with($directory, '/') ? $directory : $root.'/'.$directory);
if ($directory === false || dirname($directory) !== $root || ! in_array(basename($directory), ['.elide-instrumented', '.elide-lazy-instrumented'], true)) {
    throw new RuntimeException('Only the separate .elide-instrumented diagnostic artifact may be modified.');
}
require $root.'/vendor/autoload.php';
$manifestFile = $directory.'/manifest.json';
$originalManifest = file_get_contents($manifestFile);
$manifest = json_decode($originalManifest, true, flags: JSON_THROW_ON_ERROR);
if (in_array('release.immutable', $manifest['intrinsics'] ?? [], true)) {
    throw new RuntimeException('Instrumentation requires normal verified artifacts, never immutable bypass.');
}
$selectors = [
    'di' => ['eligible' => ['constructor:App\\ElideProbe\\Root'], 'fallback' => ['di:fallback']],
    'method' => ['eligible' => ['method:methodProbe'], 'fallback' => ['method:fallback']],
    'facade' => ['eligible' => ['facade:value'], 'fallback' => ['facade:fallback']],
    'pipeline' => ['eligible' => ['pipeline:handle'], 'fallback' => ['pipeline:fallback']],
    'route' => ['eligible' => ['route:show'], 'fallback' => ['route:fallback']],
    'graphs' => ['eligible' => ['graph:succeeded'], 'fallback' => ['graph:fallback']],
];
$report = ['schema_version' => 1, 'diagnostic_only' => true, 'global' => '__elide_integration_hits', 'original_manifest_sha256' => hash('sha256', $originalManifest), 'selectors' => $selectors, 'injections' => [], 'files' => []];
file_put_contents($directory.'.original-manifest.json', $originalManifest);
$parser = (new ParserFactory)->createForNewestSupportedVersion();
foreach (['BuildsServices.php', 'CallsServices.php', 'GraphFactories.php', 'ControllerDispatcher.php', 'framework/Facade.php', 'framework/Pipeline.php'] as $relative) {
    $path = $directory.'/'.$relative;
    if (! is_file($path)) {
        continue;
    }
    if (($manifest['artifacts'][$relative] ?? null) !== hash_file('sha256', $path)) {
        throw new RuntimeException('Diagnostic input artifact failed its original fingerprint: '.$relative);
    }
    $before = hash_file('sha256', $path);
    $nodes = $parser->parse(file_get_contents($path));
    $visitor = new class($relative, $report['injections']) extends NodeVisitorAbstract
    {
        private array $methods = [];

        private array $cases = [];

        private const PREFIX = 'App\\ElideProbe\\';

        public function __construct(private string $file, private array &$injections) {}

        private function tick(string $key): Node\Expr
        {
            $this->injections[$key] = ($this->injections[$key] ?? 0) + 1;
            $slot = new Node\Expr\ArrayDimFetch(new Node\Expr\ArrayDimFetch(new Node\Expr\Variable('GLOBALS'), new Node\Scalar\String_('__elide_integration_hits')), new Node\Scalar\String_($key));

            return new Node\Expr\Assign($slot, new Node\Expr\BinaryOp\Plus(new Node\Expr\BinaryOp\Coalesce(clone $slot, new Node\Scalar\Int_(0)), new Node\Scalar\Int_(1)));
        }

        private function hit(string $key): Node\Stmt\Expression
        {
            return new Node\Stmt\Expression($this->tick($key));
        }

        private function counted(Node\Expr $expression, string $key): Node\Expr
        {
            // Same-frame, single original evaluation; diagnostic fixture returns values,
            // never references. No helper closure or extra invocation frame is added.
            return new Node\Expr\Ternary($this->tick($key), $expression, clone $expression);
        }

        private function probeObject(Node\Expr $object): Node\Expr
        {
            return new Node\Expr\FuncCall(new Node\Name\FullyQualified('str_starts_with'), [
                new Node\Arg(new Node\Expr\FuncCall(new Node\Name\FullyQualified('get_debug_type'), [new Node\Arg($object)])),
                new Node\Arg(new Node\Scalar\String_(self::PREFIX)),
            ]);
        }

        private function countedProbe(Node\Expr $expression, string $key, Node\Expr $object): Node\Expr
        {
            return new Node\Expr\Ternary($this->probeObject($object), $this->counted($expression, $key), clone $expression);
        }

        private function variable(mixed $value, string $name): bool
        {
            return $value instanceof Node\Expr\Variable && $value->name === $name;
        }

        private function literalCall(mixed $expression, string $method): bool
        {
            return $expression instanceof Node\Expr\MethodCall && $expression->name instanceof Node\Identifier && $expression->name->toString() === $method;
        }

        /** Only the complete compiler-owned direct call branch is an eligible selector. */
        private function directPipelineBranch(Node\Stmt\If_ $node): bool
        {
            if ($node->else !== null || $node->elseifs !== [] || count($node->stmts) !== 2
                || ! $node->stmts[0] instanceof Node\Stmt\Expression || ! $node->stmts[0]->expr instanceof Node\Expr\Assign
                || ! $this->variable($node->stmts[0]->expr->var, 'carry')
                || ! $node->stmts[1] instanceof Node\Stmt\Return_) {
                return false;
            }
            $call = $node->stmts[0]->expr->expr;
            $returned = $node->stmts[1]->expr;
            if (! $this->literalCall($call, 'handle') || ! $this->variable($call->var, 'pipe') || count($call->args) !== 2
                || ! $this->literalCall($returned, 'handleCarry') || ! $this->variable($returned->var, 'this') || count($returned->args) !== 1) {
                return false;
            }
            foreach ([[$call->args[0], 'passable'], [$call->args[1], 'stack'], [$returned->args[0], 'carry']] as [$argument, $variable]) {
                if (! $argument instanceof Node\Arg || $argument->name !== null || $argument->byRef || $argument->unpack || ! $this->variable($argument->value, $variable)) {
                    return false;
                }
            }
            $condition = $node->cond;
            if ($condition instanceof Node\Expr\BinaryOp\BooleanAnd) {
                $empty = $condition->left;
                if (! $empty instanceof Node\Expr\BinaryOp\Identical || ! $this->variable($empty->left, 'parameters')
                    || ! $empty->right instanceof Node\Expr\Array_ || $empty->right->items !== []) {
                    return false;
                }
                $condition = $condition->right;
            }
            if (! $condition instanceof Node\Expr\Match_ || ! $condition->cond instanceof Node\Expr\ClassConstFetch
                || ! $this->variable($condition->cond->class, 'this') || ! $condition->cond->name instanceof Node\Identifier
                || $condition->cond->name->toLowerString() !== 'class') {
                return false;
            }
            $printer = new Standard;
            $proof = static fn (string $class, string $group): string => '(\\Elide\\Generated\\PipelinePlans::$accepted['.var_export($class, true).'] ??= \\Elide\\Runtime\\DefinitionPlan::accepts('.var_export($class, true).', \\Elide\\Generated\\PipelinePlans::'.$group.'['.var_export($class, true).']))';
            $pipelines = [];
            foreach ($condition->arms as $arm) {
                if ($arm->conds === null) {
                    continue;
                }
                if (count($arm->conds) !== 1 || ! $arm->conds[0] instanceof Node\Scalar\String_
                    || ! in_array($arm->conds[0]->value, ['Illuminate\\Pipeline\\Pipeline', 'Illuminate\\Routing\\Pipeline'], true)) {
                    return false;
                }
                $pipes = (new NodeFinder)->find($arm->body, static fn (Node $candidate): bool => $candidate instanceof Node\Expr\Match_);
                if (count($pipes) !== 1) {
                    return false;
                }
                $pipeArms = [];
                foreach ($pipes[0]->arms as $pipeArm) {
                    if ($pipeArm->conds === null) {
                        continue;
                    }
                    if (count($pipeArm->conds) !== 1 || ! $pipeArm->conds[0] instanceof Node\Scalar\String_) {
                        return false;
                    }
                    $class = $pipeArm->conds[0]->value;
                    $pipeArms[] = var_export($class, true).' => '.$proof($class, 'PIPES');
                }
                if ($pipeArms === []) {
                    return false;
                }
                $pipeArms[] = 'default => false';
                $eligible = 'match (\\get_debug_type($pipe)) {'.implode(',', $pipeArms).'}';
                $class = $arm->conds[0]->value;
                $pipelines[] = var_export($class, true).' => '.$proof($class, 'PIPELINES').' && isset($this->method) && $this->method === \'handle\' && '.$eligible;
            }
            if ($pipelines === []) {
                return false;
            }
            $pipelines[] = 'default => false';
            $expected = (new ParserFactory)->createForNewestSupportedVersion()->parse('<?php $guard = match ($this::class) {'.implode(',', $pipelines).'};')[0]->expr->expr;

            return $printer->prettyPrintExpr($expected) === $printer->prettyPrintExpr($condition);
        }

        private function probeCondition(string $variable): Node\Expr
        {
            return new Node\Expr\BinaryOp\BooleanAnd(
                new Node\Expr\Isset_([new Node\Expr\Variable($variable)]),
                new Node\Expr\BinaryOp\BooleanAnd(
                    new Node\Expr\FuncCall(new Node\Name\FullyQualified('is_string'), [new Node\Arg(new Node\Expr\Variable($variable))]),
                    new Node\Expr\FuncCall(new Node\Name\FullyQualified('str_starts_with'), [new Node\Arg(new Node\Expr\Variable($variable)), new Node\Arg(new Node\Scalar\String_(self::PREFIX))])));
        }

        private function guardedHit(string $key, string $variable): Node\Stmt\If_
        {
            return new Node\Stmt\If_($this->probeCondition($variable), ['stmts' => [$this->hit($key)]]);
        }

        public function enterNode(Node $node)
        {
            if ($node instanceof Node\Stmt\ClassMethod) {
                $new = (new NodeFinder)->findFirst($node->stmts ?? [], static fn (Node $candidate): bool => $candidate instanceof Node\Expr\New_ && $candidate->class instanceof Node\Name && $candidate->class->toString() === self::PREFIX.'GraphRoot');
                $this->methods[] = ['name' => $node->name->toString(), 'probe_graph' => $new !== null];
            } elseif ($node instanceof Node\FunctionLike) {
                $this->methods[] = ['name' => '', 'probe_graph' => false];
            }
            if ($node instanceof Node\Stmt\Case_) {
                $this->cases[] = $node->cond instanceof Node\Scalar\String_ ? $node->cond->value : null;
            }
        }

        public function leaveNode(Node $node)
        {
            if ($node instanceof Node\Stmt\Case_) {
                array_pop($this->cases);
            }
            if ($node instanceof Node\FunctionLike) {
                array_pop($this->methods);
            }
            $method = end($this->methods) ?: ['name' => '', 'probe_graph' => false];
            if (in_array($this->file, ['BuildsServices.php', 'GraphFactories.php'], true)) {
                $expression = $node instanceof Node\Stmt\Return_ ? $node->expr : ($node instanceof Node\Stmt\Expression && $node->expr instanceof Node\Expr\Assign ? $node->expr->expr : null);
                if ($expression instanceof Node\Expr\New_ && $expression->class instanceof Node\Name && str_starts_with($expression->class->toString(), self::PREFIX)) {
                    return [$this->hit('constructor:'.$expression->class->toString()), $node];
                }
                if ($node instanceof Node\Stmt\Return_ && $node->expr instanceof Node\Expr\StaticCall
                    && $node->expr->class instanceof Node\Name && $node->expr->class->toString() === 'parent'
                    && $node->expr->name instanceof Node\Identifier && $node->expr->name->toString() === 'build') {
                    return [$this->guardedHit('di:fallback', 'concrete'), $node];
                }
                if ($node instanceof Node\Stmt\Return_ && $method['probe_graph'] && str_starts_with($method['name'], '__elidePure_')) {
                    if ($this->variable($node->expr, 'object')) {
                        return [$this->hit('graph:succeeded'), $node];
                    }
                    if ($node->expr instanceof Node\Expr\ConstFetch && strtolower($node->expr->name->toString()) === 'null') {
                        return [$this->hit('graph:fallback'), $node];
                    }
                }
            }
            if ($this->file === 'CallsServices.php') {
                $expression = $node instanceof Node\Stmt\Return_ ? $node->expr : ($node instanceof Node\Stmt\Expression && $node->expr instanceof Node\Expr\Assign ? $node->expr->expr : null);
                if ($this->literalCall($expression, 'methodProbe')) {
                    return [$this->hit('method:methodProbe'), $node];
                }
                if ($node instanceof Node\Stmt\Return_ && $this->literalCall($node->expr, '__elideCallFallback')) {
                    return [$this->guardedHit('method:fallback', 'elideClass'), $node];
                }
            }
            if ($this->file === 'ControllerDispatcher.php' && $node instanceof Node\Stmt\Return_) {
                if (end($this->cases) === self::PREFIX.'ProbeController::show' && $this->variable($node->expr, 'parameters')) {
                    return [$this->hit('route:show'), $node];
                }
                if ($node->expr instanceof Node\Expr\StaticCall && $node->expr->class instanceof Node\Name && $node->expr->class->toString() === 'parent') {
                    return [new Node\Stmt\If_($this->probeObject(new Node\Expr\Variable('instance')), ['stmts' => [$this->hit('route:fallback')]]), $node];
                }
            }
            if ($this->file === 'framework/Facade.php' && $node instanceof Node\MatchArm) {
                if ($node->conds !== null && count($node->conds) === 1 && $node->conds[0] instanceof Node\Scalar\String_ && $node->conds[0]->value === 'value' && $this->literalCall($node->body, 'value')) {
                    $node->body = new Node\Expr\Ternary(new Node\Expr\BinaryOp\Identical(new Node\Expr\ClassConstFetch(new Node\Name('static'), 'class'), new Node\Scalar\String_(self::PREFIX.'ProbeFacade')), $this->counted($node->body, 'facade:value'), clone $node->body);
                } elseif ($node->conds === null && $node->body instanceof Node\Expr\MethodCall && $this->variable($node->body->var, 'instance') && $this->variable($node->body->name, 'method')) {
                    $node->body = new Node\Expr\Ternary(new Node\Expr\BinaryOp\Identical(new Node\Expr\ClassConstFetch(new Node\Name('static'), 'class'), new Node\Scalar\String_(self::PREFIX.'ProbeFacade')), $this->counted($node->body, 'facade:fallback'), clone $node->body);
                }
            }
            if ($this->file === 'framework/Pipeline.php' && $node instanceof Node\Stmt\If_ && $this->directPipelineBranch($node)) {
                $call = $node->stmts[0]->expr;
                $call->expr = $this->countedProbe($call->expr, 'pipeline:handle', new Node\Expr\Variable('pipe'));
            }
            if ($this->file === 'framework/Pipeline.php' && $node instanceof Node\Expr\Ternary && $this->literalCall($node->if, 'handle') && $this->variable($node->if->var, 'pipe')) {
                $node->if = $this->countedProbe($node->if, 'pipeline:handle', new Node\Expr\Variable('pipe'));
            }
            if ($this->file === 'framework/Pipeline.php' && $node instanceof Node\Expr\Ternary
                && $node->if instanceof Node\Expr\MethodCall && $this->variable($node->if->var, 'pipe')
                && $node->if->name instanceof Node\Expr\PropertyFetch) {
                $node->if = $this->countedProbe($node->if, 'pipeline:fallback', new Node\Expr\Variable('pipe'));
            }

            return null;
        }
    };
    $nodes = (new NodeTraverser($visitor))->traverse($nodes);
    file_put_contents($path, (new Standard)->prettyPrintFile($nodes)."\n");
    $manifest['artifacts'][$relative] = hash_file('sha256', $path);
    $report['files'][$relative] = ['original_sha256' => $before, 'instrumented_sha256' => $manifest['artifacts'][$relative]];
}
foreach ($selectors as $feature => $categories) {
    foreach ($categories as $keys) {
        foreach ($keys as $key) {
            if (($report['injections'][$key] ?? 0) < 1) {
                throw new RuntimeException('Required generated selector was not found; do not convert this feature to a pass: '.$feature.'/'.$key);
            }
        }
    }
}
file_put_contents($manifestFile, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
$report['manifest_sha256'] = hash_file('sha256', $manifestFile);
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
