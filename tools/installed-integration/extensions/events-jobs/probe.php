<?php

declare(strict_types=1);

use App\ElideEventsJobs\Dependency;
use App\ElideEventsJobs\InterfaceListener;
use App\ElideEventsJobs\Listener;
use App\ElideEventsJobs\Marker;
use App\ElideEventsJobs\Payload;
use App\ElideEventsJobs\QueuedListener;
use App\ElideEventsJobs\Replacement;
use App\ElideEventsJobs\Stops;
use App\ElideEventsJobs\ThrowsListener;
use App\ElideEventsJobs\Trace;
use App\ElideEventsJobs\Wildcard;
use App\ElideEventsJobs\Work;
use Elide\Compiler\Compiler;
use Elide\Runtime\Artifact;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Jobs\SyncJob;

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: probe.php APP_ROOT native|production|diagnostic');
$mode = $argv[2] ?? '';
if (! in_array($mode, ['native', 'production', 'diagnostic'], true)) {
    throw new RuntimeException('Invalid mode');
}
require $root.'/vendor/autoload.php';
if ($mode !== 'native') {
    Artifact::verify($root.'/.elide-ej-'.$mode, autoloadFramework: false);
    require $root.'/.elide-ej-'.$mode.'/autoload.php';
}
if ($mode === 'native') {
    require $root.'/app/ElideEventsJobs/Fixture.php';
} elseif (! class_exists(Payload::class)) {
    throw new RuntimeException('Owned fixture autoload did not load the event payload');
}
$type = $mode === 'native' ? Application::class : Elide\Generated\Application::class;
$app = $type::configure(basePath: $root)->withExceptions()->create();
$app->make(Kernel::class)->bootstrap();
$app['config']->set('queue.default', 'sync');
$app['config']->set('queue.connections.sync', ['driver' => 'sync']);
$app->bind(Dependency::class, fn () => new Dependency('alpha'));
$events = $app->make(Illuminate\Contracts\Events\Dispatcher::class);
$bus = $app->make(Illuminate\Contracts\Bus\Dispatcher::class);
$GLOBALS['ej_trace'] = [];
$GLOBALS['ej_hits'] = [];
$behavior = [];
$snapshots = [];
foreach (['JobProcessing', 'JobProcessed', 'JobExceptionOccurred', 'JobFailed', 'JobAttempted'] as $short) {
    $class = 'Illuminate\\Queue\\Events\\'.$short;
    if (class_exists($class)) {
        $events->listen($class, static fn ($event) => Trace::add(['queue-event', class_basename($event)]));
    }
}
$events->listen(Payload::class, Listener::class);
$events->listen(Payload::class, Listener::class.'@custom');
$events->listen('App\\ElideEventsJobs\\*', Wildcard::class);
$events->listen(Marker::class, InterfaceListener::class);
$behavior['event-results'] = [$events->dispatch(new Payload('one')), $events->dispatch(new Payload('two'))];
$expected = [];
foreach (['one', 'two'] as $label) {
    array_push($expected, ['listener', $label, 'alpha'], ['custom', $label], ['wildcard', Payload::class, $label], ['interface', $label]);
}
if ($GLOBALS['ej_trace'] !== $expected
    || $behavior['event-results'] !== array_fill(0, 2, ['listener', 'custom', 'wildcard', 'interface'])) {
    throw new RuntimeException('Listener order control failed');
}
$snapshots['events-eligible'] = $GLOBALS['ej_hits'];
$GLOBALS['ej_hits'] = [];
$direct = new Work('direct');
$behavior['direct'] = $bus->dispatchNow($direct);
$first = $direct->job;
$behavior['direct-repeat'] = $bus->dispatchNow($direct);
if ($direct->job !== $first || ! $first instanceof SyncJob || ! $direct->handled) {
    throw new RuntimeException('Direct job identity failed');
}
$syncStart = count($GLOBALS['ej_trace']);
$sync = new Work('sync');
$behavior['sync-return'] = $bus->dispatchSync($sync);
if ($sync->handled) {
    throw new RuntimeException('SyncQueue serialization bypassed');
}
$behavior['sync-trace'] = array_slice($GLOBALS['ej_trace'], $syncStart);
$expectedSync = [['queue-event', 'JobProcessing'], ['before', 'sync'], ['work', 'sync', 'alpha', true], ['after', 'sync'], ['queue-event', 'JobProcessed']];
if (class_exists(JobAttempted::class)) {
    $expectedSync[] = ['queue-event', 'JobAttempted'];
}
if ($behavior['sync-trace'] !== $expectedSync) {
    throw new RuntimeException('SyncQueue success order control failed');
}
$queued = new Work('dispatch');
$behavior['dispatch-return'] = $bus->dispatch($queued);
if ($queued->handled) {
    throw new RuntimeException('dispatch queue serialization bypassed');
}
$snapshots['jobs-eligible'] = $GLOBALS['ej_hits'];
$GLOBALS['ej_hits'] = [];
// Recorder establishes enqueue intent only. No worker or queued handle runs.
$record = new class
{
    public array $jobs = [];

    public ?string $connectionName = null;

    public function connection($name)
    {
        $this->connectionName = $name;

        return $this;
    }

    public function pushOn($queue, $job)
    {
        $this->save('push', $queue, null, $job);
    }

    public function laterOn($queue, $delay, $job)
    {
        $this->save('later', $queue, $delay, $job);
    }

    private function save($kind, $queue, $delay, $job): void
    {
        $this->jobs[] = [$kind, $this->connectionName, $queue, $delay, $job::class, $job->class, $job->method, $job->data[0]->label, $job->tries, $job->backoff, $job->timeout, $job->maxExceptions, $job->afterCommit];
    }
};
$isolated = new Dispatcher($app);
$isolated->setQueueResolver(fn () => $record);
$isolated->listen('intent', QueuedListener::class);
$payload = new Payload('intent');
$isolated->dispatch('intent', [$payload]);
$isolated->dispatch('intent', [new Payload('declined', false)]);
$behavior['queue-intent'] = $record->jobs;
if ($payload->label !== 'intent'
    || $record->jobs !== [['later', 'record', 'emails', 7, CallQueuedListener::class, QueuedListener::class, 'handle', 'intent-checked', 3, 4, 12, 2, false]]) {
    throw new RuntimeException('Queue intent control failed');
}
$snapshots['intent'] = $GLOBALS['ej_hits'];
$GLOBALS['ej_hits'] = [];
$app->bind(Listener::class, fn () => new Replacement);
$behavior['rebound-event'] = $events->dispatch(new Payload('rebound'));
if ($behavior['rebound-event'] !== ['replacement', 'custom', 'wildcard', 'interface']) {
    throw new RuntimeException('Rebound event result failed');
}
$app->bind(Dependency::class, fn () => new Dependency('beta'));
$behavior['rebound-job'] = $bus->dispatchNow(new Work('beta'));
$app->bindMethod(Work::class.'@handle', static function ($work, $container) {
    Trace::add(['bound', $work->label, $container->make(Dependency::class)->value]);

    return 'bound';
});
$behavior['bound-direct'] = $bus->dispatchNow(new Work('bound-direct'));
$bus->dispatchSync(new Work('bound-sync'));
$snapshots['mutations'] = $GLOBALS['ej_hits'];
$GLOBALS['ej_hits'] = [];
// Replace the binding with a live callback delegating to the actual handle;
// retaining the previous bound callback would mask handle failure.
$app->bindMethod(Work::class.'@handle', static function ($work, $container) {
    return $work->handle($container->make(Dependency::class));
});
$events->listen('failure', ThrowsListener::class);
$events->listen('failure', static function () {
    Trace::add(['unexpected-after-throw']);
});
try {
    $events->dispatch('failure', [new Payload('failure')]);
    throw new LogicException('Expected listener failure absent');
} catch (RuntimeException $error) {
    $behavior['event-exception'] = [$error::class, $error->getMessage()];
}
$beforeFailure = count($GLOBALS['ej_trace']);
try {
    $bus->dispatchSync(new Work('failure', true));
    throw new LogicException('Expected job failure absent');
} catch (RuntimeException $error) {
    $behavior['job-exception'] = [$error::class, $error->getMessage()];
}
$behavior['failure-trace'] = array_slice($GLOBALS['ej_trace'], $beforeFailure);
$expectedFailure = [['queue-event', 'JobProcessing'], ['before', 'failure'], ['work', 'failure', 'beta', true], ['after', 'failure'], ['queue-event', 'JobExceptionOccurred'], ['failed-hook', 'failure', 'job expected failure'], ['queue-event', 'JobFailed']];
if (class_exists(JobAttempted::class)) {
    $expectedFailure[] = ['queue-event', 'JobAttempted'];
}
if ($behavior['failure-trace'] !== $expectedFailure) {
    throw new RuntimeException('Failure lifecycle order control failed');
}
$bus->dispatchSync(new Work('recovered'));
$events->listen('recovered', static fn () => 'recovered');
$behavior['recovery'] = $events->dispatch('recovered');
$events->listen('stopped', Stops::class);
$events->listen('stopped', static function () {
    Trace::add(['unexpected-after-stop']);
});
$behavior['stopped'] = $events->dispatch('stopped', [new Payload('stop')]);
if ($behavior['rebound-job'] !== 'beta'
    || $behavior['bound-direct'] !== 'bound'
    || $behavior['recovery'] !== ['recovered']
    || $behavior['stopped'] !== []
    || $behavior['event-exception'] !== [RuntimeException::class, 'event expected failure']
    || $behavior['job-exception'] !== [RuntimeException::class, 'job expected failure']
    || ! in_array(['bound', 'bound-sync', 'beta'], $GLOBALS['ej_trace'], true)) {
    throw new RuntimeException('Mutation/recovery control failed');
}
foreach ($GLOBALS['ej_trace'] as $entry) {
    if (str_starts_with($entry[0], 'unexpected-')) {
        throw new RuntimeException('Unexpected listener execution');
    }
}
$snapshots['failure-recovery'] = $GLOBALS['ej_hits'];
$behavior['trace'] = $GLOBALS['ej_trace'];
foreach ($snapshots as $phase => $counts) {
    $snapshots[$phase] = (object) $counts;
}
$classes = [];
foreach ([Compiler::class, $app::class, Dispatcher::class, Illuminate\Bus\Dispatcher::class] as $class) {
    $classes[$class] = (new ReflectionClass($class))->getFileName();
}
if (! str_starts_with($classes[Compiler::class], $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Installed package bypassed');
}
if ($mode !== 'native') {
    foreach ([Dispatcher::class, Illuminate\Bus\Dispatcher::class] as $class) {
        if (! str_starts_with($classes[$class], $root.'/.elide-ej-'.$mode.'/framework/')) {
            throw new RuntimeException('SDK overlay inactive');
        }
    }
}
if ($mode !== 'native') {
    Artifact::verify($root.'/.elide-ej-'.$mode);
}
echo json_encode([
    'behavior' => $behavior,
    'evidence' => [
        'mode' => $mode,
        'php' => PHP_VERSION,
        'compiler_file' => $classes[Compiler::class],
        'classes' => $classes,
        'snapshots' => $snapshots,
        'artifact_dir' => $mode === 'native' ? null : $root.'/.elide-ej-'.$mode,
        'manifest_sha256' => $mode === 'native'
            ? null
            : hash_file('sha256', $root.'/.elide-ej-'.$mode.'/manifest.json'),
        'framework' => Application::VERSION,
        'claim' => 'synchronous queue roundtrip and recorded enqueue intent; no real asynchronous worker lifecycle',
    ],
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
