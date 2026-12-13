<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\Filesystem;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;

$root = sys_get_temp_dir().'/elide-transient-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
mkdir($root.'/app');
try {
    $manifest = (new Compiler)->run(new Configuration($root, passes: ['container'], intrinsics: ['framework.stock-helpers']));
    $active = array_filter($manifest['diagnostics'], static fn ($entry) => $entry->pass === 'container-transients' && $entry->status === 'compiled') !== [];
    if (! $active && Application::VERSION === '13.46.0') {
        throw new RuntimeException('Expected the supported container protocol to activate.');
    }
    (new Compiler)->run(new Configuration($root, passes: ['container'], output: '.guarded'));
    if (str_contains(file_get_contents($root.'/.guarded/framework/Container.php'), '__elideTransientPolicies')) {
        throw new RuntimeException('Transient protocol needs the explicit stock-helper contract.');
    }
    $lookup = 'if (! \\class_exists($abstract)) {';
    $imports = $manifest['framework_overlays'][Container::class]['builtins'] ?? [];
    $qualified = in_array('class_exists', $imports, true);
    if (($qualified !== (substr_count(file_get_contents($root.'/.elide/framework/Container.php'), $lookup) === 1))
        || str_contains(file_get_contents($root.'/.guarded/framework/Container.php'), $lookup)
        || (! $qualified && in_array(Application::VERSION, ['12.77.0', '13.46.0'], true))) {
        throw new RuntimeException('Unexpected stock class lookup in the container.');
    }
    $source = <<<'SOURCE'
use Illuminate\Container\Container;
if ($argv[1] === 'shadow') {
    eval('namespace Illuminate\\Container; function is_null($value) { ++$GLOBALS["nullCalls"]; return \\is_null($value); }');
    $GLOBALS['nullCalls'] = 0;
}
if ($argv[1] === 'preloaded') { class_exists(Container::class); }
if ($argv[1] !== 'native') { require __DIR__.'/.elide/autoload.php'; }

if ($argv[1] === 'class-shadow') {
    eval('namespace Illuminate\\Container; function class_exists($name, $autoload = true) { ++$GLOBALS["lookupCalls"]; return \\class_exists($name, $autoload); }');
    $GLOBALS['lookupCalls'] = 0;
}
class Probe extends Container {
    public array $observed = [];
    public function put($key, $value) { $this->$key = $value; }
    public function state() {
        return [$this->with, $this->buildStack, array_keys($this->resolved), array_keys((array)$this->instances),
            array_keys($this->checkedForAttributeBindings), $this->checkedForSingletonOrScopedAttributes, $this->scopedInstances];
    }
    public function build($concrete) {
        $this->observed[] = ['build', is_string($concrete) ? $concrete : 'closure', $this->with, debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']];
        return parent::build($concrete);
    }
    public function silent() { return $this->resolve(Service::class, [], false); }
}
class CustomAlias extends Probe {
    public function getAlias($abstract) { $this->observed[]='alias'; return parent::getAlias($abstract); }
}
class CustomContext extends Probe {
    protected function getContextualConcrete($abstract) { $this->observed[]='context'; return parent::getContextualConcrete($abstract); }
}
class CustomBefore extends Probe {
    protected function fireBeforeResolvingCallbacks($abstract, $parameters=[]) { $this->observed[]='before'; parent::fireBeforeResolvingCallbacks($abstract,$parameters); }
}
class CustomBeforeArray extends Probe {
    protected function fireBeforeCallbackArray($abstract, $parameters, array $callbacks) { $this->observed[]='before-array'; parent::fireBeforeCallbackArray($abstract,$parameters,$callbacks); }
}
class CustomIsset extends Probe {
    public function __isset($key) { $this->observed[]='isset'; return false; }
}
class CustomGet extends Probe {
    public function __get($key) { $this->observed[]='get'; return parent::__get($key); }
}
class CustomStorage extends Probe { protected $instances=[]; }
class HookedContext extends Probe {
    public $contextual = [] { get { $this->observed[]='contextual'; return $this->contextual; } }
}
class Hooked extends Probe {
    protected $extenders = [] { get { $this->observed[]='extenders'; return $this->extenders; } }
}
class CustomConcrete extends Probe {
    protected function getConcrete($abstract) { $this->observed[]='concrete'; return parent::getConcrete($abstract); }
}
class CustomShared extends Probe {
    public function isShared($abstract) { $this->observed[]='shared'; return parent::isShared($abstract); }
}
class CustomScopes extends Probe {
    protected function getScopedTyped(ReflectionClass|string $reflection): ?string {
        $this->observed[]='scope'; return parent::getScopedTyped($reflection);
    }
}
class CustomExtenders extends Probe {
    protected function getExtenders($abstract) { $this->observed[]='extend'; return parent::getExtenders($abstract); }
}
class Service {
    public static $action;
    public function __construct(public int $number = 11) {
        if (self::$action) { (self::$action)(); }
    }
}
class Other {}
#[\Illuminate\Container\Attributes\Scoped] class PerScope {}
#[\Illuminate\Container\Attributes\Singleton] class Once {}
class NeedsService { public function __construct(public Service $service) {} }
$cases = [];
foreach ([Probe::class, CustomAlias::class, CustomContext::class, CustomBefore::class, CustomBeforeArray::class, CustomIsset::class, CustomGet::class, CustomStorage::class, HookedContext::class, Hooked::class, CustomConcrete::class, CustomShared::class, CustomScopes::class, CustomExtenders::class] as $class) {
    $c = new $class;
    $first = $c->make(Service::class);
    $second = $c->make(Service::class);
    $cases[$class] = [$first !== $second, $second->number, $c->observed, $c->state()];
}
foreach (['plain','alias','parameter','instance','scoped','singleton','nested','context','before','during','during-alias','during-instance','during-share','during-scope','during-nested','during-throw','extender-throw','after-throw','silent','resolve-hooks','bound','opaque','opaque-instances','opaque-aliases','global-before','context-array'] as $scenario) {
    $c = new Probe;
    $c->make(Service::class);
    $c->observed=[];
    $name=Service::class;
    $parameters=[];
    $extension=static function($value) use ($c) { $c->observed[]='extension'; return new Other; };
    $callback=static function() use ($c) { $c->observed[]='resolved'; };
    $fail=static function(){ throw new RuntimeException('stopped'); };
    $c->resolving(Service::class,$callback);
    $c->afterResolving(Service::class,static function() use ($c) { $c->observed[]='after'; });
    if ($scenario==='parameter') $parameters=['number'=>17];
    if ($scenario==='alias') $c->alias(Service::class,$name='sample');
    if ($scenario==='instance') $c->instance(Service::class,new Other);
    if ($scenario==='scoped') $name=PerScope::class;
    if ($scenario==='singleton') $name=Once::class;
    if ($scenario==='nested') $name=NeedsService::class;
    if ($scenario==='context') {
        $name=NeedsService::class;
        $c->when(NeedsService::class)->needs(Service::class)->give(static fn()=>new Service(19));
    }
    if ($scenario==='before') $c->beforeResolving(Service::class,static fn()=> $c->instance(Service::class,new Other));
    if ($scenario==='during') Service::$action=static fn()=> $c->extend(Service::class,$extension);
    if ($scenario==='during-alias') Service::$action=static function() use ($c,$extension) { $c->alias(Other::class,Service::class); $c->extend(Other::class,$extension); };
    if ($scenario==='during-instance') Service::$action=static fn()=> $c->instance(Service::class,new Other);
    if ($scenario==='during-share') Service::$action=static fn()=> $c->put('bindings',[Service::class=>['shared'=>true,'concrete'=>static fn()=>new Other]]);
    if ($scenario==='during-scope') Service::$action=static fn()=> $c->put('checkedForSingletonOrScopedAttributes',[Service::class=>'scoped']);
    if ($scenario==='during-nested') Service::$action=static fn()=> $c->make(Other::class);
    if ($scenario==='during-throw') Service::$action=$fail;
    if ($scenario==='extender-throw') $c->extend(Service::class,$fail);
    if ($scenario==='after-throw') $c->afterResolving(Service::class,$fail);
    if ($scenario==='resolve-hooks') $c->resolving(static function() use ($c,$callback) { $c->afterResolving(Service::class,$callback); });
    if ($scenario==='bound') $c->bind(Service::class,static fn()=>new Other);
    if ($scenario==='opaque-instances') $c->put('instances',new ArrayObject([Service::class=>new Other]));
    if ($scenario==='opaque-aliases') $c->put('aliases',new ArrayObject([Service::class=>Other::class]));
    if ($scenario==='global-before') $c->beforeResolving(static fn()=> $c->instance(Service::class,new Other));
    if ($scenario==='context-array') $c->put('contextual',[0=>[Service::class=>Other::class]]);
    if ($scenario==='opaque') $c->put('extenders',new ArrayObject([Service::class=>[$extension]]));
    try {
        $first=$scenario==='silent' ? $c->silent() : $c->make($name,$parameters);
        Service::$action=null;
        $second=$c->make($name);
        $result=[$first::class,$first instanceof NeedsService ? $first->service->number : ($first->number??null),$second::class,$first===$second];
    } catch (Throwable $error) {
        $result=[$error::class,$error->getMessage()];
    } finally {
        Service::$action=null;
    }
    $cases[$scenario]=[$result,$c->observed,$c->state()];
}
$autoloaded = [];
spl_autoload_register(static function ($name) use (&$autoloaded) {
    if ($name === 'LazySingleton') {
        $autoloaded[] = $name;
        eval('#[\\Illuminate\\Container\\Attributes\\Singleton] class LazySingleton {}');
    }
});
$c = new Probe;
if (!$c->isShared('LazySingleton') || !$c->isShared('LazySingleton') || $autoloaded !== ['LazySingleton']) {
    throw new RuntimeException('Shared lookup did not retain autoload and scope detection.');
}
if ($argv[1] === 'class-shadow' && !$GLOBALS['lookupCalls']) { throw new RuntimeException('No native class lookup calls.'); }
if ($argv[1] === 'shadow' && !$GLOBALS['nullCalls']) { throw new RuntimeException('No native helper calls.'); }
$policy=(new ReflectionMethod(Container::class,'resolve'))->getStaticVariables()['__elideTransientPolicies']??[];
echo json_encode([$cases,$policy,(new ReflectionClass(Container::class))->getFileName(),opcache_get_status(false)['jit']['on']??false], JSON_THROW_ON_ERROR);
SOURCE;
    Filesystem::write($root.'/probe.php', '<?php require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';'.$source);
    $cases = $policies = $owners = [];
    $jit = opcache_get_status(false)['jit']['on'] ?? false;
    $variants = ['candidate', 'preloaded'];
    if ($qualified) {
        $variants[] = 'class-shadow';
    }
    if (in_array('is_null', $imports, true)) {
        $variants[] = 'shadow';
    }
    if ($jit) {
        $variants[] = 'fresh';
    }
    foreach (['native', ...$variants] as $mode) {
        $command = [PHP_BINARY];
        foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $key) {
            $value = ini_get($key);
            if ($jit && $key === 'opcache.file_update_protection') {
                $value = $mode === 'fresh' ? '60' : '0';
            }
            array_push($command, '-d', $key.'='.$value);
        }
        $process = proc_open([...$command, $root.'/probe.php', $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            throw new RuntimeException('Failed to start transient parity worker.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0 || $stderr !== '') {
            throw new RuntimeException("Transient $mode parity worker exited $status. ".$stderr.$stdout);
        }
        [$cases[$mode], $policies[$mode], $owners[$mode], $workerJit] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
        if ($workerJit !== $jit) {
            throw new RuntimeException("Transient $mode worker JIT state changed.");
        }
    }
    foreach (['shadow', 'class-shadow'] as $mode) {
        if (isset($owners[$mode]) && ($owners[$mode] !== $owners['native'] || $policies[$mode] !== [])) {
            throw new RuntimeException("Overridden helper in $mode did not select native container.");
        }
    }
    // Composer itself requires class_exists, so test the declaration guard before bootstrap.
    $disabled = <<<'PHP'
require $argv[1];
$allowed = static fn () => Elide\Runtime\FrameworkOverlay::stockBuiltins(Illuminate\Container\Container::class, ['class_exists']);
if (function_exists('class_exists') || $allowed()) { exit(1); }
eval('function class_exists($name, $autoload = true) { return true; }');
if (!function_exists('class_exists') || $allowed()) { exit(2); }
PHP;
    $process = proc_open([PHP_BINARY, '-d', 'disable_functions=class_exists', '-r', $disabled, dirname(__DIR__).'/src/Runtime/FrameworkOverlay.php'], [], $pipes);
    if (! is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('Disabled or user-defined class_exists accepted as a stock builtin.');
    }
    if ($jit && ($owners['fresh'] !== $owners['native'] || $policies['fresh'] !== [])) {
        throw new RuntimeException('Fresh JIT worker did not use the native container.');
    }
    foreach ($cases['native'] as $name => $expected) {
        foreach ($variants as $mode) {
            if ($cases[$mode][$name] !== $expected) {
                throw new RuntimeException("$mode differs for $name ".json_encode([$expected, $cases[$mode][$name]]));
            }
        }
    }
    $expectedPolicies = $active ? ['Probe' => true, 'CustomAlias' => false, 'CustomContext' => false, 'CustomBefore' => false, 'CustomBeforeArray' => false, 'CustomIsset' => false, 'CustomGet' => false, 'CustomStorage' => false, 'HookedContext' => false, 'Hooked' => true, 'CustomConcrete' => true, 'CustomShared' => true, 'CustomScopes' => true, 'CustomExtenders' => true] : [];
    if ($policies['preloaded'] !== [] || $policies['candidate'] !== $expectedPolicies) {
        throw new RuntimeException('Unexpected transient policy '.json_encode($policies));
    }
    if ($qualified) {
        eval('namespace Illuminate\\Container; function class_exists($name, $autoload = true) { return \\class_exists($name, $autoload); }');
        $shadow = (new Compiler)->run(new Configuration($root, passes: ['container'], output: '.shadow', intrinsics: ['framework.stock-helpers']));
        if (in_array('class_exists', $shadow['framework_overlays'][Container::class]['builtins'] ?? [], true)
            || str_contains(file_get_contents($root.'/.shadow/framework/Container.php'), $lookup)) {
            throw new RuntimeException('Preexisting class lookup override was specialized.');
        }
    }
    echo count($cases['native']).' transient parity cases, '.($active ? 'active' : 'native fallback')."\n";
} finally {
    Filesystem::remove($root);
}
