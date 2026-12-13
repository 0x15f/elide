<?php

namespace Bench;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class Leaf
{
    public function value(): int
    {
        return 7;
    }
}

final class Branch
{
    public function __construct(public Leaf $leaf) {}

    public function value(): int
    {
        return $this->leaf->value() * 2;
    }
}

final class Graph
{
    public function __construct(public Leaf $leaf, public Branch $branch) {}

    public function value(): int
    {
        return $this->leaf->value() + $this->branch->value();
    }
}

final class ScopeState
{
    public function __construct(public string $requestId) {}
}

final class Input extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => 'required|string|min:2|max:30', 'items' => 'required|array', 'items.*.count' => 'required|integer|min:1'];
    }
}

final class FeedController
{
    public function __invoke(Request $request, Graph $graph, ScopeState $scope): array
    {
        $requestId = $request->header('X-Bench-Request');
        if ($scope->requestId !== $requestId || app(ScopeState::class) !== $scope) {
            throw new \RuntimeException('Octane scoped state leaked or duplicate scope identity');
        }
        $page = (int) $request->query('page', 1);
        if ($page < 1 || $page > 10) {
            abort(422);
        }
        $rows = Article::query()->select(['id', 'author_id', 'title', 'published_at', 'expires_at', 'metadata'])->addSelect(\Rawdog\rawdog('length(title) AS title_length'))->with('author:id,name')->orderBy('id')->offset(($page - 1) * 20)->limit(20)->get()->toArray();

        return ['request' => $requestId, 'graph' => $graph->value(), 'page' => $page, 'data' => $rows];
    }
}

final class ItemController
{
    public function __invoke(Request $request, Graph $graph, ScopeState $scope, string $id): array
    {
        if ($scope->requestId !== $request->header('X-Bench-Request') || app(ScopeState::class) !== $scope) {
            throw new \RuntimeException('Octane scoped state leaked');
        }
        $row = Article::query()->select(['id', 'author_id', 'title', 'published_at', 'expires_at', 'metadata'])->addSelect(\Rawdog\rawdog('length(title) AS title_length'))->with('author:id,name')->findOrFail($id);

        return ['request' => $scope->requestId, 'graph' => $graph->value(), 'data' => $row->toArray()];
    }
}

final class FrameworkController
{
    public function __invoke(Input $request, Graph $graph, ScopeState $scope): array
    {
        if ($scope->requestId !== $request->header('X-Bench-Request') || app(ScopeState::class) !== $scope) {
            throw new \RuntimeException('Octane scoped state leaked');
        }
        $rows = DB::table('articles')->select('id')->addSelect(\Rawdog\rawdog('length(title) AS title_length'))->where('id', '<=', 3)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        return ['request' => $scope->requestId, 'name' => $request->validated('name'), 'counts' => array_column($request->validated('items'), 'count'), 'graph' => $graph->value(), 'data' => $rows];
    }
}

final class ProbeMiddleware
{
    public static int $count = 0;

    public static ?string $generation = null;

    public function handle($request, $next)
    {
        if ($request->is('bench/health')) {
            return $next($request);
        }
        self::$generation ??= getmypid().'-'.bin2hex(random_bytes(6));
        self::$count++;
        $response = $next($request);
        $response->headers->set('X-Bench-Generation', self::$generation);
        $response->headers->set('X-Bench-Worker-Count', (string) self::$count);

        return $response;
    }
}

final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ScopeState::class, fn ($app) => new ScopeState($app->make('request')->header('X-Bench-Request', 'missing')));
        $this->app->singleton(Leaf::class);
    }
}
