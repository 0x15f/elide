<?php

declare(strict_types=1);

use App\StableWeb\Account;
use App\StableWeb\Member;
use App\StableWeb\Policy;
use App\StableWeb\Scope;
use App\StableWeb\Stage;
use Elide\Generated\ControllerDispatcher;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Contracts\ControllerDispatcher as Dispatcher;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;

function ensure(bool $valid, string $reason): void
{
    if (! $valid) {
        throw new RuntimeException($reason);
    }
}

$root = getcwd();
require $root.'/vendor/autoload.php';
$mode = $argv[1];
ensure(in_array($mode, ['native', 'production'], true), 'Select an execution mode.');
$compiled = $mode === 'production';
if ($compiled) {
    require $root.'/.elide-web/autoload.php';
}
$type = $compiled ? Elide\Generated\Application::class : Application::class;
$app = $type::configure(basePath: $root)
    ->withRouting(using: static function () {
        Route::middleware('web')->group(static function () {
            Route::get('/state', [Account::class, 'state']);
            Route::post('/login', [Account::class, 'login']);
            Route::post('/change/{member}', [Account::class, 'change'])->middleware(['auth', 'can:update,member']);
            Route::post('/logout', [Account::class, 'logout'])->middleware('auth');
        });
    })
    ->withMiddleware(static fn ($middleware) => $middleware->prepend(Stage::class))
    ->withExceptions()
    ->create();
$app->scoped(Scope::class);
if ($compiled) {
    $app->bind(Dispatcher::class, ControllerDispatcher::class);
}
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
ensure($app->environment('production') && ! $app->runningUnitTests(), 'Production environment required for CSRF checks.');
$app['config']->set([
    'app.debug' => false,
    'app.key' => 'base64:'.base64_encode(random_bytes(32)),
    'auth.defaults.guard' => 'web',
    'auth.guards.web' => ['driver' => 'session', 'provider' => 'members'],
    'auth.providers.members' => ['driver' => 'eloquent', 'model' => Member::class],
    'hashing.driver' => 'bcrypt',
    'hashing.bcrypt.rounds' => 4,
    'database.default' => 'probe',
    'database.connections.probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
    'session.cookie' => 'web_probe',
    'session.driver' => 'array',
    'session.http_only' => true,
    'session.secure' => true,
    'session.same_site' => 'lax',
    'session.lottery' => [0, 100],
]);
$app->make(Gate::class)->policy(Member::class, Policy::class);
$database = $app['db']->connection();
$database->getSchemaBuilder()->create('members', static function (Blueprint $table) {
    $table->id();
    $table->string('email')->unique();
    $table->string('password');
    $table->rememberToken();
    $table->integer('edits')->default(0);
});
$credentials = [];
foreach ([1, 2] as $id) {
    $email = 'actor'.$id.'@example.test';
    $password = bin2hex(random_bytes(16));
    $credentials[$id] = compact('email', 'password');
    $database->table('members')->insert(['id' => $id, 'email' => $email, 'password' => $app['hash']->make($password)]);
}

// A jar stores only encrypted response cookies. Keep logical session IDs in memory
// to check continuity and rotation, never in the returned evidence.
$jars = [];
$ids = [];
$tokens = [];
$rows = [];
$previous = null;
$send = static function (string $label, string $client, string $path, string $csrf = 'self', ?array $fields = null) use (
    &$jars, &$ids, &$tokens, &$rows, &$previous, $app, $kernel, $database
) {
    $app['auth']->forgetGuards();
    $app['session.store']->flush();
    $app['cookie']->flushQueuedCookies();
    $app->forgetScopedInstances();
    $server = ['HTTP_ACCEPT' => 'application/json'];
    $method = $path === 'state' ? 'GET' : 'POST';
    if ($method === 'POST' && $csrf !== 'missing') {
        $server['HTTP_X_XSRF_TOKEN'] = $jars[$csrf === 'self' ? $client : $csrf]['XSRF-TOKEN'];
    }
    $request = Request::create('https://example.test/'.$path, $method, $fields ?? [], $jars[$client] ?? [], server: $server);
    $response = $kernel->handle($request);
    $scope = $app->make(Scope::class);
    ensure($scope !== $previous, $label.' leaked a scope.');
    $previous = $scope;
    $actor = $request->user()?->getKey();
    $status = $response->getStatusCode();
    $body = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    $session = $request->session();
    $id = $session->getId();
    $token = $session->token();
    $kernel->terminate($request, $response);
    $rotation = isset($ids[$client]) ? ($ids[$client] !== $id ? 'rotated' : 'same') : 'new';
    ensure(is_string($token) && strlen($token) >= 32, $label.' missing CSRF token.');
    if (isset($tokens[$client])) {
        ensure(($tokens[$client] !== $token) === ($rotation === 'rotated'), $label.' CSRF rotation mismatch.');
    }
    $ids[$client] = $id;
    $tokens[$client] = $token;
    if (isset($ids['a'], $ids['b'])) {
        ensure($ids['a'] !== $ids['b'] && $tokens['a'] !== $tokens['b'], $label.' shared session or token.');
    }

    $issued = [];
    foreach ($response->headers->getCookies() as $cookie) {
        $name = $cookie->getName();
        ensure(! isset($issued[$name]) && in_array($name, ['web_probe', 'XSRF-TOKEN'], true), $label.' unexpected cookie.');
        ensure($cookie->isSecure() && $cookie->getSameSite() === 'lax' && $cookie->getPath() === '/', $label.' cookie flags.');
        ensure($cookie->isHttpOnly() === ($name === 'web_probe'), $label.' HTTP-only flag.');
        $value = $cookie->getValue();
        ensure(is_string($value) && $value !== '' && $value !== $id && $value !== $token, $label.' cookie encryption.');
        $issued[$name] = $value;
    }
    ensure(isset($issued['web_probe']) && isset($issued['XSRF-TOKEN']) === ($status !== 419), $label.' missing cookie.');
    $jars[$client] = $issued + ($jars[$client] ?? []);
    $rows[] = [
        'label' => $label,
        'status' => $status,
        'actor' => $actor,
        'session' => $rotation,
        'trace' => $scope->trace,
        'body' => $body,
        'writes' => $database->table('members')->orderBy('id')->pluck('edits')->all(),
    ];
};

$send('guest-a', 'a', 'state');
$send('guest-b', 'b', 'state');
$send('anonymous', 'a', 'change/1');
$send('missing-token', 'a', 'login', 'missing', $credentials[1]);
$send('other-token', 'a', 'login', 'b', $credentials[1]);
$send('bad-password', 'a', 'login', fields: ['password' => 'wrong'] + $credentials[1]);
$jars['before'] = $jars['a'];
$send('login-a', 'a', 'login', fields: $credentials[1]);
$send('stale-login-token', 'a', 'change/1', 'before');
$send('prior-cookie', 'before', 'state');
$send('guest-after-login', 'b', 'state');
$send('login-b', 'b', 'login', fields: $credentials[2]);
$send('denied-a', 'a', 'change/2');
$send('allowed-b', 'b', 'change/2');
$send('denied-b', 'b', 'change/1');
$send('allowed-a', 'a', 'change/1');
$send('absent', 'a', 'change/3');
$jars['tampered'] = $jars['a'];
$jars['tampered']['web_probe'][0] = $jars['tampered']['web_probe'][0] === 'a' ? 'b' : 'a';
$send('tampered-cookie', 'tampered', 'state');
$send('logout-other-token', 'a', 'logout', 'b');
$send('still-a', 'a', 'state');
$jars['saved'] = $jars['a'];
$send('logout-a', 'a', 'logout');
$send('after-logout', 'a', 'state');
$send('replay', 'saved', 'state');
$send('anonymous-again', 'a', 'change/1');
$send('still-b', 'b', 'state');
$send('allowed-b-again', 'b', 'change/2');
$send('logout-b', 'b', 'logout');
$send('last-guest', 'b', 'state');

$owners = [];
foreach (['application' => $app::class, 'dispatcher' => $app->make(Dispatcher::class)::class,
    'account' => Account::class, 'facade' => Facade::class, 'scope' => Scope::class] as $role => $class) {
    $file = (new ReflectionClass($class))->getFileName();
    ensure(str_starts_with($file, $root.'/'), 'Unexpected owner.');
    $owners[$role] = ['class' => $class, 'file' => substr($file, strlen($root) + 1), 'sha256' => hash_file('sha256', $file)];
}
echo json_encode(['mode' => $mode, 'php' => PHP_VERSION, 'laravel' => Application::VERSION, 'jit' => opcache_get_status(false)['jit']['on'] ?? false, 'owners' => $owners, 'rows' => $rows], JSON_THROW_ON_ERROR), PHP_EOL;
