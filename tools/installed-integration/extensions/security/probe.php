<?php

declare(strict_types=1);
use App\ElideCompat\LiveValue;
use App\ElideCompat\Policy;
use App\ElideCompat\Record;
use App\ElideCompat\RuntimeAction;
use App\ElideCompat\ScopedToken;
use App\ElideCompat\Stage;
use Elide\Compiler\Compiler;
use Elide\Generated\ControllerDispatcher;
use Elide\Runtime\Artifact;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Route;
use Illuminate\Validation\Validator;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('APP_ROOT required');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['native', 'production', 'instrumented'], true)) {
    throw new RuntimeException('Invalid mode');
}
require $root.'/vendor/autoload.php';
$GLOBALS['compat_trace'] = [];
$GLOBALS['compat_hits'] = [];
if ($mode !== 'native') {
    require $root.'/.elide-compat-'.$mode.'/autoload.php';
}
$type = $mode === 'native' ? Application::class : Elide\Generated\Application::class;
$app = $type::configure(basePath: $root)->withRouting(using: static function () use ($root) {
    require $root.'/routes/elide-compat.php';
}
)->withMiddleware(static function ($middleware) {
    $middleware->append(Stage::class);
}
)->withExceptions()->create();
$app->scoped(ScopedToken::class);
if ($mode !== 'native') {
    $app->bind(Illuminate\Routing\Contracts\ControllerDispatcher::class, ControllerDispatcher::class);
}
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app['config']->set('app.debug', false);
$app['config']->set('app.locale', 'en');
$app['config']->set('compat.prefix', 'first');
$app['config']->set('auth.guards.probe', ['driver' => 'compat-request', 'provider' => null]);
$app['auth']->viaRequest('compat-request', static function ($request) {
    $id = $request->header('X-Compat-User');
    $GLOBALS['compat_trace'][] = ['auth', $id];

    return in_array($id, ['1', '2'], true) ? new GenericUser(['id' => (int) $id]) : null;
}
);
$app->make(Gate::class)->policy(Record::class, Policy::class);
$requests = [
    ['guest', 'GET', '/compat/secure/7', [], null, 401],
    ['denied', 'GET', '/compat/secure/7', [], '2', 403],
    ['allowed', 'GET', '/compat/secure/7', [], '1', 200],
    ['guest-after-auth', 'GET', '/compat/secure/7', [], null, 401],
    ['missing', 'GET', '/compat/secure/9', [], '1', 404],
    ['valid', 'POST', '/compat/input', ['name' => ' Ada ', 'items' => [['count' => 1]]], null, 200],
    ['invalid', 'POST', '/compat/input', ['name' => 'A', 'items' => [['count' => 0]]], null, 422],
    ['after-error', 'POST', '/compat/input', ['name' => 'banned', 'items' => [['count' => 1]]], null, 422],
    ['form-denied', 'POST', '/compat/input?allow=no', ['name' => 'Ada', 'items' => [['count' => 1]]], null, 403],
    ['valid-recovery', 'POST', '/compat/input', ['name' => ' Grace ', 'items' => [['count' => 2]]], null, 200],
    ['attribute-first', 'GET', '/compat/attribute/7', [], null, 200],
    ['attribute-config', 'GET', '/compat/attribute/7', [], null, 200],
    ['attribute-handler', 'GET', '/compat/attribute/7', [], null, 200],
    ['policy-mutated', 'GET', '/compat/secure/7', [], '1', 403],
    ['allowed-recovery', 'GET', '/compat/secure/7', [], '1', 200],
];
$results = [];
$snapshots = [];
$previousScope = 0;
foreach ($requests as [$label,$verb,$uri,$data,$user,$expected]) {
    if ($label === 'attribute-config') {
        $app['config']->set('compat.prefix', 'second');
    }
    if ($label === 'attribute-handler') {
        $app->whenHasAttribute(LiveValue::class, static fn ($attribute) => 'handler-'.$attribute->key);
    }
    $app['config']->set('compat.policy_deny', $label === 'policy-mutated');
    // RequestGuard::setRequest does not clear cached users. Same cleanup contract in every mode.
    $app['auth']->forgetGuards();
    $GLOBALS['compat_trace'] = [];
    $GLOBALS['compat_hits'] = [];
    unset($GLOBALS['compat_bound']);
    $server = ['HTTP_ACCEPT' => 'application/json'];
    if ($user !== null) {
        $server['HTTP_X_COMPAT_USER'] = $user;
    }
    $request = Request::create($uri, $verb, $data, server: $server);
    try {
        $response = $kernel->handle($request);
        $status = $response->getStatusCode();
        $body = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $kernel->terminate($request, $response);
        $trace = $GLOBALS['compat_trace'];
        $hits = $GLOBALS['compat_hits'];
    } finally {
        $app['auth']->forgetGuards();
        $app->forgetScopedInstances();
    }
    if ($status !== $expected) {
        throw new RuntimeException('Unexpected status '.$label.': '.$status);
    }
    $actions = array_values(array_filter($trace, static fn ($row) => $row[0] === 'action'));
    if (($expected === 200) !== (count($actions) === 1)) {
        throw new RuntimeException('Action execution mismatch '.$label);
    }
    $before = array_values(array_filter($trace, static fn ($row) => $row[0] === 'before'));
    if (count($before) !== 1) {
        throw new RuntimeException('Stage did not run once '.$label);
    }
    if ($before[0][1] <= $previousScope) {
        throw new RuntimeException('Scoped token leaked between requests '.$label);
    }
    $previousScope = $before[0][1];
    if ($actions !== [] && end($actions[0]) !== $before[0][1]) {
        throw new RuntimeException('Scope not shared '.$label);
    }
    if ($response->headers->get('X-Compat') !== 'stage') {
        throw new RuntimeException('Middleware response header missing '.$label);
    }
    $terminations = array_values(array_filter($trace, static fn ($r) => $r[0] === 'terminate'));
    if (count($terminations) !== 1 || $terminations[0][1] !== $expected || $terminations[0][2] !== $before[0][1]) {
        throw new RuntimeException('Termination/scope mismatch '.$label);
    }
    if (in_array($label, ['denied', 'allowed', 'policy-mutated', 'allowed-recovery'], true)) {
        $policies = array_values(array_filter($trace, static fn ($r) => $r[0] === 'policy'));
        if (count($policies) !== 1 || $policies[0][1] !== ($label === 'denied' ? 2 : 1) || $policies[0][2] !== 7 || $policies[0][3] !== true) {
            throw new RuntimeException('Policy/bound identity oracle '.$label);
        }
    }
    if (in_array($label, ['denied', 'allowed', 'missing', 'attribute-first', 'attribute-config', 'attribute-handler', 'policy-mutated', 'allowed-recovery'], true)) {
        $bindings = array_values(array_filter($trace, static fn ($r) => $r[0] === 'binding'));
        if (count($bindings) !== 1 || $bindings[0][1] !== ($label === 'missing' ? '9' : '7')) {
            throw new RuntimeException('Implicit binding oracle '.$label);
        }
    }
    if ($label === 'allowed' && ! (array_values(array_filter($trace, static fn ($r) => $r[0] === 'policy'))[0][3] ?? false)) {
        throw new RuntimeException('Policy did not receive bound object');
    }
    if ($label === 'valid' && ($body['validated'] ?? null) !== ['name' => 'Ada', 'items' => [['count' => 1]]]) {
        throw new RuntimeException('Valid payload not normalized');
    }
    if ($label === 'valid-recovery' && ($body['validated'] ?? null) !== ['name' => 'Grace', 'items' => [['count' => 2]]]) {
        throw new RuntimeException('Validation recovery payload');
    }
    if ($label === 'invalid' && (! isset($body['errors']['name']) || ! isset($body['errors']['items.0.count']))) {
        throw new RuntimeException('Missing real validation errors');
    }
    if ($label === 'after-error' && ($body['errors']['name'] ?? null) !== ['compat-after-denied']) {
        throw new RuntimeException('After callback did not fail validation');
    }
    if ($label === 'guest-after-auth' && array_filter($trace, static fn ($r) => $r[0] === 'auth' && $r[1] !== null)) {
        throw new RuntimeException('Principal leaked into guest');
    }
    if ($label === 'attribute-first' && ($body['value'] ?? null) !== 'first') {
        throw new RuntimeException('Attribute initial value');
    }
    if ($label === 'attribute-config' && ($body['value'] ?? null) !== 'second') {
        throw new RuntimeException('Attribute config mutation frozen');
    }
    if ($label === 'attribute-handler' && ($body['value'] ?? null) !== 'handler-prefix') {
        throw new RuntimeException('Attribute handler mutation frozen');
    }
    $results[$label] = ['status' => $status, 'body' => $body, 'header' => $response->headers->get('X-Compat'), 'trace' => $trace];
    $snapshots[$label] = $hits;
}
// Independent absent-at-compile controller is the native metadata fallback control.
eval('namespace App\\ElideCompat; final class RuntimeAction extends \\Illuminate\\Routing\\Controller {public function execute(){return "runtime-action";}}');
$route = new Route('GET', '/compat-runtime', static fn () => null);
$route->bind(Request::create('/compat-runtime'));
$GLOBALS['compat_hits'] = [];
$runtime = $app->make(Illuminate\Routing\Contracts\ControllerDispatcher::class)->dispatch($route, new RuntimeAction, 'execute');
if ($runtime !== 'runtime-action') {
    throw new RuntimeException('Runtime fallback failed');
}
$snapshots['runtime-fallback'] = $GLOBALS['compat_hits'];
$compiler = (new ReflectionClass(Compiler::class))->getFileName();
if (! str_starts_with($compiler, $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Installed compiler ownership changed');
}
if ($mode !== 'native') {
    Artifact::verify($root.'/.elide-compat-'.$mode);
}
$artifactDirectory = $mode === 'native' ? null : $root.'/.elide-compat-'.$mode;
$boundDispatcher = $app->make(Illuminate\Routing\Contracts\ControllerDispatcher::class);
$classes = [];
foreach ([
    'application' => $app::class,
    'controller' => Controller::class,
    'controller_dispatcher' => Illuminate\Routing\ControllerDispatcher::class,
    'validator' => Validator::class,
    'pipeline' => Pipeline::class,
    'bound_dispatcher' => $boundDispatcher::class,
] as $role => $class) {
    $reflection = new ReflectionClass($class);
    $file = $reflection->getFileName();
    $classes[$role] = [
        'class' => $reflection->getName(),
        'file' => $file,
        'generated' => $artifactDirectory !== null && is_string($file) && str_starts_with($file, $artifactDirectory.'/'),
    ];
}
echo json_encode([
    'behavior' => ['requests' => $results, 'runtime' => $runtime],
    'evidence' => [
        'mode' => $mode,
        'php' => PHP_VERSION,
        'framework' => Application::VERSION,
        'compiler' => $compiler,
        'artifact_dir' => $artifactDirectory,
        'classes' => $classes,
        'snapshots' => $snapshots,
    ],
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
