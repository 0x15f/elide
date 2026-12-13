<?php

declare(strict_types=1);

use App\ElideTransactions\Changed;
use App\ElideTransactions\Committed;
use App\ElideTransactions\CommittedListener;
use App\ElideTransactions\DeferredListener;
use App\ElideTransactions\ImmediateListener;
use App\ElideTransactions\Ledger;
use App\ElideTransactions\QueuedListener;
use App\ElideTransactions\Work;
use Elide\Runtime\Artifact;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Application;

$root = getcwd();
$mode = $argv[1] ?? '';
$directory = $root.'/.elide-transactions';
require $root.'/vendor/autoload.php';
if ($mode === 'production') {
    Artifact::verify($directory, autoloadFramework: false);
    require $directory.'/autoload.php';
    if (! class_exists(Changed::class)) {
        throw new RuntimeException('Generated autoloader missed fixture');
    }
    $type = Elide\Generated\Application::class;
} elseif ($mode === 'native') {
    require $root.'/app/ElideTransactions/Fixture.php';
    $type = Application::class;
} else {
    throw new RuntimeException('Unknown mode');
}

$app = $type::configure(basePath: $root)->withExceptions()->create();
$app->make(Kernel::class)->bootstrap();
$database = realpath($argv[2]);
if (! $database || ! is_file($database) || filesize($database) !== 0) {
    throw new RuntimeException('Expected fresh empty database');
}
$sqlite = ['driver' => 'sqlite', 'database' => $database];
$app['config']->set([
    'database.default' => 'writer',
    'database.connections.writer' => $sqlite,
    'database.connections.observer' => $sqlite,
    'queue.default' => 'sync',
    'queue.connections.sync' => ['driver' => 'sync', 'after_commit' => false],
]);
$writer = $app['db']->connection('writer');
$observer = $app['db']->connection('observer');
if ($writer->getPdo() === $observer->getPdo()) {
    throw new RuntimeException('Distinct SQLite connections required');
}
$writer->statement('CREATE TABLE entries (label TEXT PRIMARY KEY)');
$ledger = new Ledger($writer, $observer);
$app->instance(Ledger::class, $ledger);
$events = $app->make(Dispatcher::class);
$bus = $app->make(Illuminate\Contracts\Bus\Dispatcher::class);
$events->listen(Changed::class, ImmediateListener::class);
$events->listen(Changed::class, DeferredListener::class);
$events->listen(Changed::class, QueuedListener::class);
$events->listen(Committed::class, CommittedListener::class);

$jobs = [];
$write = static function (string $label) use ($writer, $ledger, $events, $bus, &$jobs): void {
    $writer->table('entries')->insert(['label' => $label]);
    $writer->afterCommit(static fn () => $ledger->record('after-commit', $label));
    $writer->afterRollBack(static fn () => $ledger->record('after-rollback', $label));
    $events->dispatch(new Changed($label));
    $events->dispatch(new Committed($label));
    $jobs[] = $before = (new Work($label, 'immediate-job'))->beforeCommit();
    $jobs[] = $after = (new Work($label, 'deferred-job'))->afterCommit();
    $bus->dispatch($before);
    $bus->dispatch($after);
    $ledger->record('pending', $label);
};

$writer->transaction(static fn () => $write('commit'));
$writer->beginTransaction();
$write('rollback');
$writer->rollBack();

foreach (['discard-inner', 'discard-outer', 'keep-both'] as $case) {
    $writer->beginTransaction();
    $write($case.'-parent');
    $writer->beginTransaction();
    $write($case.'-child');
    if ($case === 'discard-inner') {
        $writer->rollBack();
    } else {
        $writer->commit();
    }
    $ledger->record('savepoint-closed', $case.'-child');
    if ($case === 'discard-outer') {
        $writer->rollBack();
    } else {
        $writer->commit();
    }
}

try {
    $writer->transaction(static function () use ($write): void {
        $write('exception');
        throw new DomainException('expected transaction failure');
    });
    throw new RuntimeException('Transaction exception suppressed');
} catch (DomainException $failure) {
    if ($failure->getMessage() !== 'expected transaction failure') {
        throw $failure;
    }
    $ledger->record('caught', 'exception');
}
$writer->transaction(static fn () => $write('recovery'));
foreach ($jobs as $job) {
    if ($job->handled || $job->job !== null) {
        throw new RuntimeException('Expected a separate deserialized job instance');
    }
}
if ($writer->transactionLevel() || $writer->getPdo()->inTransaction() || $observer->getPdo()->inTransaction()) {
    throw new RuntimeException('Transaction remained open');
}
$owners = [];
foreach ([$type, $events::class, $bus::class, Work::class] as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    $prefix = $mode === 'production' ? $directory.'/' : ($class === Work::class ? $root.'/app/' : $root.'/vendor/laravel/framework/');
    if (! str_starts_with($path, $prefix)) {
        throw new RuntimeException('Unexpected owner for '.$class);
    }
    $owners[$class] = ['file' => substr($path, strlen($root) + 1), 'sha256' => hash_file('sha256', $path)];
}
if ($mode === 'production') {
    Artifact::verify($directory);
}
echo json_encode([
    'mode' => $mode,
    'php' => PHP_VERSION,
    'jit' => opcache_get_status(false)['jit']['on'] ?? false,
    'laravel' => Application::VERSION,
    'sqlite' => $writer->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION),
    'object_event_guard' => (new ReflectionMethod($events, 'dispatch'))->getStaticVariables()['__elideObjectPayload'] ?? null,
    'owners' => $owners,
    'behavior' => [
        'trace' => $ledger->trace,
        'writer' => $writer->table('entries')->orderBy('label')->pluck('label')->all(),
        'observer' => $observer->table('entries')->orderBy('label')->pluck('label')->all(),
    ],
], JSON_THROW_ON_ERROR), PHP_EOL;
