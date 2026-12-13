<?php
namespace ApplicationBenchmark;
interface Port { public function value(): int; }
class Leaf implements Port { public function value(): int { return 2; } }
class Branch { public function __construct(public Port $leaf) {} }
class Graph { public function __construct(public Port $leaf, public Branch $branch) {} public function value(): int { return $this->leaf->value() + $this->branch->leaf->value(); } }
class NestedGraph { public int $observed; public function __construct(public Graph $graph) { $this->observed = $graph->value(); } }
class Scope { public function __construct(public int $value) {} }
class Hop { public function __construct(public Port $leaf) {} public function handle($request, $next, $increment = '1') { $request->attributes->set('hops', $request->attributes->get('hops', 0) + (int) $increment); return $next($request); } }
class Payload { public function __construct(public int $value) {} }
class Listener { public function __construct(public Port $leaf) {} public function handle(Payload $payload) { return $payload->value + $this->leaf->value(); } }
class Job { public function __construct(public int $value) {} public function handle(Port $leaf) { return $this->value + $leaf->value(); } }
class Input extends \Illuminate\Foundation\Http\FormRequest { public function authorize(): bool { return true; } public function rules(): array { return ['name' => 'required|string|min:2|max:30', 'items' => 'required|array', 'items.*.count' => 'required|integer|min:1']; } }
class Endpoint extends \Illuminate\Routing\Controller {
    public function __invoke(Input $request, Graph $graph, Scope $scope, \Illuminate\Contracts\Bus\Dispatcher $bus, \Illuminate\Contracts\Events\Dispatcher $events): array {
        return ['name' => $request->validated('name'), 'counts' => array_column($request->validated('items'), 'count'), 'graph' => $graph->value(), 'scope' => $scope->value, 'hops' => $request->attributes->get('hops'), 'job' => $bus->dispatchNow(new Job($scope->value)), 'event' => $events->dispatch(new Payload($scope->value))];
    }
}