<?php

declare(strict_types=1);

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Runtime\Artifact;
use Illuminate\Container\BoundMethod;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Queue\Jobs\DatabaseJob;
use StableQueue\BoundWork;
use StableQueue\Scope;
use StableQueue\ScopedFacade;
use StableQueue\Work;

function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

function result(array $data): never
{
    echo json_encode($data, JSON_THROW_ON_ERROR), PHP_EOL;
    exit;
}

[, $loader, $arm, $stage] = $argv;
$root = getcwd();
require $loader;
$directory = $root.'/.elide';
if ($stage === 'compile') {
    require $root.'/app/Fixture.php';
    $manifest = (new Compiler)->run(new Configuration(
        $root, classes: [Work::class, BoundWork::class, Scope::class, ScopedFacade::class],
        passes: ['container', 'methods', 'facades', 'jobs', 'events'],
        intrinsics: ['framework.stock-helpers'],
    ));
    Artifact::verify($directory);
    foreach ([Work::class, BoundWork::class] as $class) {
        check(count(array_filter($manifest['diagnostics'], fn ($d) => $d->pass === 'methods'
            && $d->status === 'compiled' && $d->symbol === $class.'::handle')) === 1, 'Missing handle plan.');
    }
    result(['format' => Compiler::FORMAT, 'methods' => [Work::class.'::handle', BoundWork::class.'::handle']]);
}

if ($arm === 'production') {
    Artifact::verify($directory, autoloadFramework: false);
    require $directory.'/autoload.php';
    $type = Elide\Generated\Application::class;
    check((new ReflectionClass(Work::class))->getFileName() === $directory.'/source/app/Fixture.php', 'Overlay not active.');
} else {
    require $root.'/app/Fixture.php';
    $type = Application::class;
}
$app = $type::configure(basePath: $root)->withExceptions()->create();
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app['config']->set([
    'database.default' => 'sqlite',
    'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => $root.'/queue.sqlite'],
    'queue.default' => 'database',
    'queue.connections.database' => [
        'driver' => 'database', 'connection' => 'sqlite', 'table' => 'jobs',
        'queue' => 'default', 'retry_after' => 90, 'after_commit' => false,
    ],
    'queue.failed' => ['driver' => 'database-uuids', 'database' => 'sqlite', 'table' => 'failed_jobs'],
]);
$db = $app['db']->connection();
$GLOBALS['trace'] = [];
$GLOBALS['callers'] = [];
$app->scoped(Scope::class);
$app->bindMethod([BoundWork::class, 'handle'], static function (BoundWork $work, $app): void {
    $scope = $app->make(Scope::class);
    $GLOBALS['trace'][] = ['bound', $scope->sequence, $work->job instanceof DatabaseJob, $scope === ScopedFacade::current()];
});

if ($stage === 'enqueue') {
    $db->statement('CREATE TABLE jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT NOT NULL, payload TEXT NOT NULL, attempts INTEGER NOT NULL, reserved_at INTEGER, available_at INTEGER NOT NULL, created_at INTEGER NOT NULL)');
    $db->statement('CREATE TABLE failed_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT NOT NULL UNIQUE, connection TEXT NOT NULL, queue TEXT NOT NULL, payload TEXT NOT NULL, exception TEXT NOT NULL, failed_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
    foreach ([new Work('poison'), new Work('recover'), new BoundWork] as $work) {
        $app->make(Dispatcher::class)->dispatch($work);
    }
    check($GLOBALS['trace'] === [], 'Producer unexpectedly executed work.');
    result(['laravel' => Application::VERSION, 'php' => PHP_VERSION, 'queued' => $db->table('jobs')->count()]);
}

$jobs = $db->table('jobs')->orderBy('id')->get();
$labels = [];
foreach ($jobs as $i => $job) {
    $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
    check($job->attempts === 0 && $job->reserved_at === null && $job->queue === 'default'
        && $payload['data']['commandName'] === ($i === 2 ? BoundWork::class : Work::class), 'Unexpected queued payload.');
    $labels[$payload['uuid']] = ['poison', 'recover', 'bound'][$i];
}
check(count($labels) === 3, 'Expected three serialized jobs.');
foreach ([JobProcessing::class, JobProcessed::class, JobExceptionOccurred::class, JobFailed::class, JobReleasedAfterException::class, JobAttempted::class] as $event) {
    $app['events']->listen($event, static function ($event) use ($labels): void {
        $job = $event->job;
        check($event->connectionName === 'database' && $job instanceof DatabaseJob, 'Wrong connection.');
        $entry = [class_basename($event), $labels[$job->uuid()], $job->attempts(), app(Scope::class)->sequence];
        if ($event instanceof JobAttempted) {
            $entry[] = $event->successful();
        }
        $GLOBALS['trace'][] = $entry;
    });
}
$app['events']->listen(WorkerStopping::class, static function (WorkerStopping $event): void {
    // Laravel 12 does not report jobsProcessed on WorkerStopping.
    $attempts = count(array_filter($GLOBALS['trace'], fn ($entry) => $entry[0] === 'JobAttempted'));
    if (property_exists($event, 'jobsProcessed')) {
        check($event->jobsProcessed === $attempts, 'Reported attempt count differs.');
    }
    $GLOBALS['trace'][] = ['stop', $event->status, $event->reason?->value, $attempts];
});
$status = $kernel->call('queue:work', [
    'connection' => 'database', '--queue' => 'default', '--tries' => 2, '--sleep' => 0,
    '--backoff' => 0, '--timeout' => 0, '--max-time' => 30, '--stop-when-empty' => true, '--quiet' => true,
]);
check($status === 0, 'Worker exited unsuccessfully.');
$failed = $db->table('failed_jobs')->sole();
check($failed->connection === 'database' && $failed->queue === 'default' && $labels[$failed->uuid] === 'poison'
    && $failed->payload === $jobs[0]->payload && str_contains($failed->exception, 'controlled-poison'), 'Incorrect failed job.');
$caller = $arm === 'production' ? $directory.'/CallsServices.php' : (new ReflectionClass(BoundMethod::class))->getFileName();
check($GLOBALS['callers'] === array_fill(0, 4, $caller), 'Unexpected handle caller.');
result([
    'trace' => $GLOBALS['trace'], 'remaining' => $db->table('jobs')->count(), 'failed' => $labels[$failed->uuid],
    'handle_calls' => count($GLOBALS['callers']), 'caller' => basename($caller),
]);
