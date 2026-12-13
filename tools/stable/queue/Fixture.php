<?php

declare(strict_types=1);

namespace StableQueue;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\DatabaseJob;
use Illuminate\Support\Facades\Facade;
use RuntimeException;
use Throwable;

final class Scope
{
    public static int $next = 0;

    public int $sequence;

    public function __construct()
    {
        $this->sequence = ++self::$next;
    }

    public function current(): self
    {
        return $this;
    }
}

final class ScopedFacade extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Scope::class;
    }
}

final class Work implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    public function __construct(public string $label) {}

    public function handle(Scope $scope): void
    {
        // Observe the actual call site without modifying the generated artifact.
        $GLOBALS['callers'][] = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['file'];
        $GLOBALS['trace'][] = ['handle', $this->label, $this->attempts(), $scope->sequence,
            $this->job instanceof DatabaseJob, $scope === app(Scope::class), $scope === ScopedFacade::current()];
        if ($this->label === 'poison' || $this->attempts() === 1) {
            throw new RuntimeException('controlled-'.$this->label);
        }
    }

    public function failed(?Throwable $error): void
    {
        $GLOBALS['trace'][] = ['failure-hook', $this->label, $error?->getMessage()];
    }
}

final class BoundWork implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    public function handle(Scope $scope): void
    {
        throw new RuntimeException('Live method binding was bypassed.');
    }
}
