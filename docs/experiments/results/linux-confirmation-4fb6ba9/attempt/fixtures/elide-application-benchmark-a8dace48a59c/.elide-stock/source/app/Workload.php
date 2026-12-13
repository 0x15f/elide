<?php

namespace ApplicationBenchmark;

interface Port
{
    public function value(): int;
}
class Leaf implements \ApplicationBenchmark\Port
{
    public function value(): int
    {
        return 2;
    }
}
class Branch
{
    public function __construct(public \ApplicationBenchmark\Port $leaf)
    {
    }
}
class Graph
{
    public function __construct(public \ApplicationBenchmark\Port $leaf, public \ApplicationBenchmark\Branch $branch)
    {
    }
    public function value(): int
    {
        return $this->leaf->value() + $this->branch->leaf->value();
    }
}
class NestedGraph
{
    public int $observed;
    public function __construct(public \ApplicationBenchmark\Graph $graph)
    {
        $this->observed = $graph->value();
    }
}
class Scope
{
    public function __construct(public int $value)
    {
    }
}
class Hop
{
    public function __construct(public \ApplicationBenchmark\Port $leaf)
    {
    }
    public function handle($request, $next, $increment = '1')
    {
        $request->attributes->set('hops', $request->attributes->get('hops', 0) + (int) $increment);
        return $next($request);
    }
}
class Payload
{
    public function __construct(public int $value)
    {
    }
}
class Listener
{
    public function __construct(public \ApplicationBenchmark\Port $leaf)
    {
    }
    public function handle(\ApplicationBenchmark\Payload $payload)
    {
        return $payload->value + $this->leaf->value();
    }
}
class Job
{
    public function __construct(public int $value)
    {
    }
    public function handle(\ApplicationBenchmark\Port $leaf)
    {
        return $this->value + $leaf->value();
    }
}
class Input extends \Illuminate\Foundation\Http\FormRequest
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
class Endpoint extends \Illuminate\Routing\Controller
{
    public function __invoke(\ApplicationBenchmark\Input $request, \ApplicationBenchmark\Graph $graph, \ApplicationBenchmark\Scope $scope, \Illuminate\Contracts\Bus\Dispatcher $bus, \Illuminate\Contracts\Events\Dispatcher $events): array
    {
        return ['name' => $request->validated('name'), 'counts' => array_column($request->validated('items'), 'count'), 'graph' => $graph->value(), 'scope' => $scope->value, 'hops' => $request->attributes->get('hops'), 'job' => $bus->dispatchNow(new \ApplicationBenchmark\Job($scope->value)), 'event' => $events->dispatch(new \ApplicationBenchmark\Payload($scope->value))];
    }
}
