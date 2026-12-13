<?php

declare(strict_types=1);

use Elide\Compiler\CallbackPolicy;
use Elide\Compiler\ClassResolutionPolicy;
use Elide\Compiler\EloquentRecipe;
use Elide\Compiler\NativeMethod;
use Elide\Compiler\NativeSerializerRecipe;
use Elide\Support\Filesystem;
use Illuminate\Container\Child;
use Illuminate\Container\Container;
use PhpParser\Node\Scalar\String_;
use SdkFixture\Resolver;

require dirname(__DIR__).'/vendor/autoload.php';

$root = sys_get_temp_dir().'/elide-sdk-ownership-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
try {
    // Collapse each namespace separately to force identical source coordinates.
    $fixture = <<<'PHP'
namespace Illuminate\Container {
    class Neighbor {
        public function fireAfterResolvingAttributeCallbacks(array $attributes, $object) { foreach ($attributes as $attribute) {} }
        protected function resolveClass(\ReflectionParameter $parameter) {
            $className = Util::getParameterClassName($parameter);
            if ($parameter->isDefaultValueAvailable() && ! $this->bound($className)) { return $parameter->getDefaultValue(); }
            try { return $parameter->isVariadic() ? $this->resolveVariadicClass($parameter) : $this->make($className); }
            catch (\Illuminate\Contracts\Container\BindingResolutionException $e) {
                if ($parameter->isVariadic()) { array_pop($this->with); return []; }
                throw $e;
            }
        }
    }
    trait Owner {
        protected function lookup(\ReflectionParameter $parameter) { return $this->bound('always'); }
        public function label() { return 'owned'; }
    }
    class Container {
        use Owner { lookup as resolveClass; }
        public function fireAfterResolvingAttributeCallbacks(array $attributes, $object) { echo 'observable'; }
    }
    class Child extends Container {}
}
namespace Illuminate\Database\Eloquent {
    class Neighbor { public function __call($method, $arguments) { return 'neighbor'; } }
    trait Owner { public function dispatch($method, $arguments) { return 'owned'; } }
    class Builder { use Owner { dispatch as __call; } }
}
namespace SdkFixture {
    class Neighbor { public function transform() { return 'neighbor'; } }
    class Resolver { public function transform() { return 'owned'; } }
}
PHP;
    Filesystem::write($root.'/fixture.php', "<?php\n".str_replace('}namespace ', "}\nnamespace ", str_replace("\n", '', $fixture)));
    require $root.'/fixture.php';

    if (CallbackPolicy::forContainer([]) !== [] || ClassResolutionPolicy::boundOnlyForDefaults()) {
        throw new RuntimeException('A neighboring method incorrectly authorized a container shortcut.');
    }
    foreach ([
        fn () => NativeMethod::read(Container::class, 'resolveClass'),
        fn () => EloquentRecipe::make('example'),
    ] as $recipe) {
        try {
            $recipe();
        } catch (LogicException) {
            continue;
        }
        throw new RuntimeException('A renamed trait method borrowed a neighboring recipe.');
    }
    $serialize = new ReflectionMethod(NativeSerializerRecipe::class, 'method');
    $result = $serialize->invoke(null, Resolver::class, 'transform');
    foreach ([$result['node'], NativeMethod::read(Child::class, 'label')] as $node) {
        $literal = $node->stmts[0]->expr;
        if (! $literal instanceof String_ || $literal->value !== 'owned') {
            throw new RuntimeException('Expected the declaring class or inherited trait body.');
        }
    }
    echo "PASS: SDK source ownership, inherited traits, renamed methods and same-line neighbors.\n";
} finally {
    Filesystem::remove($root);
}
