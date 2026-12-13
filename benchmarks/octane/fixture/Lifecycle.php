<?php

namespace Bench;

use Illuminate\Container\Container;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

final class LifecycleSubject
{
    public function __construct(public ScopeState $scope, public string $label = 'original') {}

    public function read(): string
    {
        return $this->label.':'.$this->scope->requestId;
    }
}

final class LifecycleFacade extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LifecycleSubject::class;
    }
}

final class LifecycleService
{
    public function __construct(public ScopeState $scope, public string $label = 'original') {}

    public function read(): string
    {
        return $this->label.':'.$this->scope->requestId;
    }
}

final class LifecycleFailure extends RuntimeException
{
    public function __construct(private array $body)
    {
        parent::__construct('Controlled lifecycle failure');
    }

    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        return LifecycleController::response($this->body, true);
    }
}

final class LifecycleController
{
    private static array $events = [];

    public function __invoke(Request $request, Graph $graph, ScopeState $scope, string $phase): JsonResponse
    {
        $id = $request->header('X-Bench-Request');
        if (! in_array($phase, ['clean', 'swap', 'fail', 'recover'], true) || ! is_string($id) || ! preg_match('/^q[0-9]{4}$/D', $id)) {
            abort(400);
        }

        self::$events = [];
        $app = app();
        if ($app->bound(LifecycleSubject::class) || $app->bound(LifecycleService::class)) {
            throw new RuntimeException('Worker retained an earlier binding.');
        }
        $before = LifecycleFacade::read();
        $same = LifecycleFacade::getFacadeRoot()->scope === $scope;
        if ($phase === 'swap' || $phase === 'fail') {
            $replacement = new LifecycleSubject($scope, 'swapped');
            LifecycleFacade::swap($replacement);
            if ($app->make(LifecycleSubject::class) !== $replacement || LifecycleFacade::getFacadeRoot() !== $replacement) {
                throw new RuntimeException('Facade swap missed the live container.');
            }

            $app->bind(LifecycleService::class, static fn () => new LifecycleService($scope, 'bound'));
            $app->beforeResolving(LifecycleService::class, static function () use ($id) {
                self::$events[] = 'before:'.$id;
            });
            $app->resolving(LifecycleService::class, static function (LifecycleService $service) {
                self::$events[] = 'resolving:'.$service->read();
            });
            $app->afterResolving(LifecycleService::class, static function (LifecycleService $service) {
                self::$events[] = 'after:'.$service->read();
            });
        }

        $service = $app->make(LifecycleService::class);
        $body = [
            'request' => $id,
            'phase' => $phase,
            'scope' => $scope->requestId,
            'same_scope' => $same && $service->scope === $scope && $app->make(ScopeState::class) === $scope,
            'graph' => $graph->value(),
            'before' => $before,
            'after' => LifecycleFacade::read(),
            'service' => $service->read(),
            'events' => self::$events,
        ];
        // Deliberately leave the sandbox dirty, including on the exception path.
        if ($phase === 'fail') {
            throw new LifecycleFailure($body);
        }

        return self::response($body, false);
    }

    public static function response(array $body, bool $handled): JsonResponse
    {
        $owner = match ((new ReflectionClass(self::class))->getFileName()) {
            base_path('app/Lifecycle.php') => 'source',
            base_path('.elide/source/app/Lifecycle.php') => 'overlay',
            default => throw new RuntimeException('Unexpected lifecycle source.'),
        };

        // The scenario only proves generated execution when both SDK dispatch
        // paths came from the artifact too. An SDK fallback must fail this gate.
        foreach ([
            [Facade::class, '__callStatic', 'Support/Facades/Facade.php'],
            [Container::class, 'resolve', 'Container/Container.php'],
            [Container::class, 'fireResolvingCallbacks', 'Container/Container.php'],
        ] as [$class, $method, $sdk]) {
            $path = $owner === 'source'
                ? 'vendor/laravel/framework/src/Illuminate/'.$sdk
                : '.elide/framework/'.basename($sdk);
            if ((new ReflectionMethod($class, $method))->getFileName() !== base_path($path)) {
                throw new RuntimeException('Unexpected SDK method source.');
            }
        }

        return new JsonResponse([...$body, 'handled' => $handled], $handled ? 409 : 200, ['X-Bench-Lifecycle' => $owner]);
    }
}
