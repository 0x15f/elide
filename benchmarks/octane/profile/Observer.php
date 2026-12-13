<?php

declare(strict_types=1);

namespace OctaneDiagnostic;

use Bench\ProbeMiddleware;
use Closure;
use ExcimerProfiler;
use Illuminate\Database\Events\QueryExecuted;
use Laravel\Octane\Swoole\WorkerState;
use RuntimeException;

final class Observer
{
    private int $requests = 0;

    private ExcimerProfiler $profiler;

    private array $totals = [];

    private int $queries = 0;

    private int $queryUs = 0;

    public function __construct(private Closure $handler, private WorkerState $state) {}

    public function __invoke($request, $response): void
    {
        $uri = explode('?', $request->server['request_uri'], 2)[0];
        if ($uri === '/bench/health' || ++$this->requests <= 256) {
            ($this->handler)($request, $response);

            return;
        }
        if ($this->requests === 257) {
            $this->start();
        }
        $route = match (true) {
            $uri === '/bench/feed' => 'feed',
            str_starts_with($uri, '/bench/item/') => 'item',
            $uri === '/bench/framework' => 'framework',
            default => throw new RuntimeException('Unrecognized profiled request'),
        };
        $this->queries = 0;
        $this->queryUs = 0;
        $before = hrtime(true);
        $this->$route($request, $response);
        $elapsed = hrtime(true) - $before;
        if ($this->queries !== ($route === 'framework' ? 1 : 2)) {
            throw new RuntimeException('Unexpected query count');
        }
        $this->totals[$route] ??= ['requests' => 0, 'queries' => 0, 'sql_us' => 0, 'callback_ns' => 0];
        $this->totals[$route]['requests']++;
        $this->totals[$route]['queries'] += $this->queries;
        $this->totals[$route]['sql_us'] += $this->queryUs;
        $this->totals[$route]['callback_ns'] += $elapsed;
        if ($this->requests === 5256) {
            $this->finish();
        }
    }

    // Keep a distinct frame for each whole Octane callback, including middleware and termination.
    private function feed($request, $response): void
    {
        ($this->handler)($request, $response);
    }

    private function item($request, $response): void
    {
        ($this->handler)($request, $response);
    }

    private function framework($request, $response): void
    {
        ($this->handler)($request, $response);
    }

    private function start(): void
    {
        $this->runtime();
        // Between requests the manager can still point at a flushed sandbox.
        // Inspect the warmed connection without asking the manager to resolve config.
        $db = $this->state->worker->application()->make('db')->getConnections()['sqlite']
            ?? throw new RuntimeException('No warmed SQLite connection');
        $db->listen(function (QueryExecuted $event) {
            if ($event->connection->getDriverName() !== 'sqlite' || ! is_numeric($event->time) || $event->time < 0) {
                throw new RuntimeException('Invalid SQLite observation');
            }
            $this->queries++;
            $this->queryUs += (int) round($event->time * 1000);
        });
        $this->profiler = new ExcimerProfiler;
        $this->profiler->setEventType(EXCIMER_CPU);
        $this->profiler->setPeriod(0.002);
        $this->profiler->start();
        $this->runtime();
    }

    private function runtime(): void
    {
        $jit = opcache_get_status(false)['jit'] ?? [];
        if (phpversion('excimer') !== '1.2.6' || ! defined('EXCIMER_CPU')
            || PHP_OS_FAMILY !== 'Linux' || PHP_ZTS || ! ($jit['on'] ?? false)
            || ini_get('opcache.jit') !== 'tracing' || ini_get('opcache.jit_buffer_size') !== '64M') {
            throw new RuntimeException('Unexpected profiling runtime');
        }
    }

    // Discard paths, arguments, source lines, closures with locations and anonymous classes.
    private static function symbol(array $frame): string
    {
        $class = $frame['class'] ?? '';
        if ($class !== '' && ! preg_match('~^(?:Illuminate|Elide|Bench|OctaneDiagnostic|Symfony|Carbon|Composer|Psr|Ramsey|League|Brick|Monolog|Dotenv|Egulias|GuzzleHttp|Doctrine|Nette|Laravel)(?:\\\\[a-zA-Z_][a-zA-Z_0-9]*)+$~D', $class)) {
            return '[other]';
        }
        $fn = $frame['function'] ?? '';
        if (str_starts_with($fn, '{closure') || isset($frame['closure_line'])) {
            $fn = '{closure}';
        } elseif (! preg_match('~^[a-zA-Z_][a-zA-Z_0-9]*$~D', $fn)) {
            $fn = '[other]';
        }

        return $class === '' ? $fn : $class.'::'.$fn;
    }

    private function finish(): void
    {
        $this->profiler->stop();
        $this->runtime();
        $log = $this->profiler->flush();
        $stacks = [];
        foreach ($log as $entry) {
            $key = implode(';', array_map(self::symbol(...), $entry->getTrace()));
            $stacks[$key] = ($stacks[$key] ?? 0) + $entry->getEventCount();
        }
        $data = json_encode([
            'event' => 'EXCIMER_CPU', 'period_ms' => 2, 'excimer' => phpversion('excimer'),
            'arch' => php_uname('m'), 'arm' => getenv('BENCH_ARM'), 'pid' => getmypid(),
            'generation' => ProbeMiddleware::$generation, 'count' => ProbeMiddleware::$count,
            'routes' => $this->totals, 'events' => $log->getEventCount(), 'stacks' => $stacks,
        ], JSON_THROW_ON_ERROR);
        $file = fopen('/work/results/'.getenv('BENCH_ARM').'/profile.json', 'xb');
        if (! $file || fwrite($file, $data) !== strlen($data) || ! fclose($file)) {
            throw new RuntimeException('Profile could not be persisted');
        }
    }
}
