<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Support\Filesystem;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;

$root = sys_get_temp_dir().'/elide-live-instances-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
$root = realpath($root);
mkdir($root.'/app');
try {
    $manifest = (new Compiler)->run(new Configuration($root, passes: ['container'], intrinsics: ['framework.stock-helpers']));
    $compiled = array_filter($manifest['diagnostics'], static fn ($entry) => $entry->pass === 'container-live-instances' && $entry->status === 'compiled') !== [];
    $native = new ReflectionClass(Container::class);
    $closure = $native->getMethod('getClosure');
    $header = '<?php require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).'; $GLOBALS["nativeContainerFile"] = '.var_export($native->getFileName(), true).';';
    Filesystem::write($root.'/run.php', $header.<<<'SOURCE'
$GLOBALS['warnings']=[];
set_error_handler(static function($number,$message,$file,$line){
 if(str_ends_with($file,'/Application.php')){$file='Application.php';}
 elseif(str_ends_with($file,'/Container.php')){$file='Container.php';}
 $GLOBALS['warnings'][]=[$number,$message,$file,$line];return true;
});
$mode=$argv[1];
if($mode==='candidate'){require __DIR__.'/.elide/autoload.php';}

class ValueBox { public function __construct(public string $label){} public function __destruct(){$GLOBALS['destruct'][]=$this->label;} }
class CustomAliasApp extends \Illuminate\Foundation\Application {public int $aliasCalls=0;public function getAlias($abstract){$this->aliasCalls++;return parent::getAlias($abstract);}}
class CustomResolveApp extends \Illuminate\Foundation\Application {public int $resolveCalls=0;protected function resolve($abstract,$parameters=[],$raiseEvents=true){$this->resolveCalls++;return parent::resolve($abstract,$parameters,$raiseEvents);}}
class CustomDeferredApp extends \Illuminate\Foundation\Application {public int $deferredCalls=0;public function isDeferredService($abstract){$this->deferredCalls++;return parent::isDeferredService($abstract);}}
class CustomBeforeApp extends \Illuminate\Foundation\Application {public int $beforeCalls=0;protected function fireBeforeResolvingCallbacks($abstract,$parameters=[]){$this->beforeCalls++;return parent::fireBeforeResolvingCallbacks($abstract,$parameters);}}
class CustomBeforeArrayApp extends \Illuminate\Foundation\Application {public int $beforeArrayCalls=0;protected function fireBeforeCallbackArray($abstract,$parameters,array $callbacks){$this->beforeArrayCalls++;return parent::fireBeforeCallbackArray($abstract,$parameters,$callbacks);}}
class CustomContextApp extends \Illuminate\Foundation\Application {public int $contextCalls=0;protected function getContextualConcrete($abstract){$this->contextCalls++;return parent::getContextualConcrete($abstract);}}
class CustomLoadDeferredApp extends \Illuminate\Foundation\Application {public int $loadChecks=0;protected function loadDeferredProviderIfNeeded($abstract){$this->loadChecks++;return parent::loadDeferredProviderIfNeeded($abstract);}}
class RedeclaredStorageApp extends \Illuminate\Foundation\Application {protected $instances=[];}
class HookedStorageApp extends \Illuminate\Foundation\Application {protected $deferredServices=[] { get { $GLOBALS['events'][]='deferred.get'; return $this->deferredServices; } set { $GLOBALS['events'][]='deferred.set'; $this->deferredServices=$value; } }}
class MagicApp extends \Illuminate\Foundation\Application {public int $issetCalls=0;public function __isset($key){$this->issetCalls++;return false;}}
class InspectApp extends \Illuminate\Foundation\Application {
 public function state():array {return ['with'=>$this->with,'resolved'=>$this->resolved,'instances'=>array_keys($this->instances),'aliases'=>$this->aliases];}
 public function setState(string $key,$value):void{$this->{$key}=$value;}
 public function unsetState(string $key):void{unset($this->{$key});}
 public function stackPointer(){return key($this->buildStack);}
 public function stackReference(array &$stack):void{$this->buildStack =& $stack;}
}
class CustomFindApp extends \Illuminate\Foundation\Application {public int $findCalls=0;protected function findInContextualBindings($abstract){$this->findCalls++;return parent::findInContextualBindings($abstract);}}
class RedeclaredStackApp extends \Illuminate\Foundation\Application {protected $buildStack=[];}
class RedeclaredReverseAliasesApp extends \Illuminate\Foundation\Application {protected $abstractAliases=[];}
class HookedStackApp extends \Illuminate\Foundation\Application {protected $buildStack=[] {&get {$GLOBALS['events'][]='stack.get';return $this->buildStack;}}}
class HookedReverseAliasesApp extends \Illuminate\Foundation\Application {protected $abstractAliases=[] {&get {$GLOBALS['events'][]='reverse.get';return $this->abstractAliases;}}}
class ContextConsumer {public function __construct(public string $token){}}
class DeferredProbeProvider extends \Illuminate\Support\ServiceProvider {
 public function register():void{$GLOBALS['events'][]='provider.register';$this->app->instance('deferred-probe','loaded');}
 public function boot():void{$GLOBALS['events'][]='provider.boot';}
}
function appOf(string $class=InspectApp::class){return new $class(__DIR__);}
function outcome(callable $callback){try{$value=$callback();return ['value'=>is_object($value)?['object'=>$value::class,'label'=>$value->label??null]:$value];}catch(Throwable $e){return ['error'=>$e::class,'message'=>str_replace(__DIR__.'/.elide/framework/Container.php', $GLOBALS['nativeContainerFile'], $e->getMessage()),'frames'=>array_map(static fn($f)=>[$f['class']??null,$f['function']],$e->getTrace())];}}
$results=[];$GLOBALS['destruct']=[];$GLOBALS['events']=[];
$app=appOf();$box=new ValueBox('first');$app->instance('probe',$box);$before=$app->state();$results['identity']=$app->make('probe')===$box;$results['state_unchanged']=$app->state()===$before;
$app->instance('probe',new ValueBox('second'));$results['replacement']=$app->make('probe')->label;$app->offsetUnset('probe');$results['unset']=outcome(fn()=>$app->make('probe'));
foreach([false,0,'text',['array'=>1],null]as$i=>$value){$app->instance('scalar-'.$i,$value);$results['scalar-'.$i]=outcome(fn()=>$app->make('scalar-'.$i));}
$shared=['n'=>1];$app->instance('array-ref',$shared);$returned=$app->make('array-ref');$returned['n']=9;$results['array_copy']=[$shared,$app->make('array-ref')];
$app->instance('alias-value','aliased');$app->alias('alias-value','alias-key');$results['alias']=$app->make('alias-key');// Native Laravel12 recursively resolves alias cycles without a terminating error.
// Exercise the cycle only when the exact known Laravel13 iterative protocol proves termination.
if (\Elide\Compiler\NativeMethod::matches(\Elide\Compiler\NativeMethod::read(\Illuminate\Container\Container::class,'getAlias'),\Elide\Compiler\LiveInstanceProtocol::METHODS['Illuminate\\Container\\Container']['getAlias'])) {$app->alias('alias-key','alias-value');$results['alias-cycle']=outcome(fn()=>$app->make('alias-key'));}

foreach([CustomAliasApp::class,CustomResolveApp::class,CustomDeferredApp::class,CustomBeforeApp::class,MagicApp::class,CustomBeforeArrayApp::class,CustomContextApp::class,CustomLoadDeferredApp::class,RedeclaredStorageApp::class,HookedStorageApp::class,CustomFindApp::class,RedeclaredStackApp::class,RedeclaredReverseAliasesApp::class,HookedStackApp::class,HookedReverseAliasesApp::class]as$class){$custom=appOf($class);$custom->instance('custom','ok');$customOutcome=outcome(fn()=>$custom->make('custom'));$results[$class]=['state'=>get_object_vars($custom),'outcome'=>$customOutcome];}
$app=appOf();$app->instance('probe','old');$app->beforeResolving('probe',static function($abstract,$params,$container){$GLOBALS['events'][]='typed.before';$container->instance('probe','before-changed');});$results['before']=$app->make('probe');
$app=appOf();$app->instance('probe','old');$app->beforeResolving(static function($abstract,$params,$container){$GLOBALS['events'][]='global.before';$container->instance('probe','global-changed');});$results['global-before']=$app->make('probe');
$app=appOf();$app->instance(ContextConsumer::class,new ContextConsumer('existing'));$app->when(ContextConsumer::class)->needs('$token')->give('contextual');$results['contextual']=$app->makeWith(ContextConsumer::class,['token'=>'override'])->token;
$app=appOf();$n=0;$app->scoped('scope',static function()use(&$n){return new ValueBox('scope'.++$n);});$results['scope1']=$app->make('scope')->label;$results['scope-warm']=$app->make('scope')->label;$app->forgetScopedInstances();$results['scope2']=$app->make('scope')->label;$app->bind('scope',static fn()=>new ValueBox('rebound'));$results['rebind']=$app->make('scope')->label;
$app=appOf();$app->setDeferredServices(['deferred-probe'=>DeferredProbeProvider::class]);$app->instance('deferred-probe','existing');$results['deferred-existing']=$app->make('deferred-probe');$app->offsetUnset('deferred-probe');$results['deferred-load']=$app->make('deferred-probe');$results['provider-events']=$GLOBALS['events'];
$app=appOf();$app->instance('probe','current');foreach([[],new stdClass,1,null,false]as$i=>$abstract){$results['invalid-'.$i]=outcome(fn()=>$app->make($abstract));}
$results['nonempty-parameters']=outcome(fn()=>$app->make('probe',['argument'=>new ValueBox('temporary-parameter')]));
$app=appOf();$app->instance('probe','live');$app->setState('aliases',new stdClass);$results['malformed-aliases']=outcome(fn()=>$app->make('probe'));
$app=appOf();$app->instance('probe','live');$app->setState('deferredServices',new stdClass);$results['malformed-deferred']=outcome(fn()=>$app->make('probe'));
$app=appOf();$app->instance('probe','live');$app->setState('instances',null);$results['null-storage']=outcome(fn()=>$app->make('probe'));
$app=appOf();$app->instance('probe','live');$app->unsetState('instances');$results['unset-storage']=outcome(fn()=>$app->make('probe'));
// Fourth private parity batch: policy is already warm; mutable maps must never be captured.
$app=appOf();$app->instance('probe','warm');$app->make('probe');
foreach (['contextual','globalBeforeResolvingCallbacks','beforeResolvingCallbacks','instances'] as $field) {
 $broken=appOf();$broken->instance('probe','live');$broken->make('probe');$broken->setState($field,new stdClass);
 $results['malformed-'.$field]=outcome(fn()=>$broken->make('probe'));
}
$app=appOf();$app->instance('probe','one');$app->make('probe');$app->alias('other','probe');$app->instance('other','two');$results['alias-after-policy']=$app->make('probe');
$app=appOf();$app->instance('probe','one');$app->make('probe');$app->beforeResolving('probe',static function($a,$p,$c){$c->instance('probe','late-before');});$results['before-after-policy']=$app->make('probe');
$app=appOf();$app->instance('probe','one');$app->make('probe');$app->flush();$results['flush-after-policy']=outcome(fn()=>$app->make('probe'));
$app=appOf();$app->instance('probe','one');$app->setState('with',[['sentinel'=>1]]);$app->setState('resolved',['untouched'=>false]);$before=$app->state();$app->make('probe');$results['nonempty-internal-state-unchanged']=$before===$app->state();
$app=appOf();$app->instance('probe','one');$app->make('probe');$results['temporary-array-parameter']=outcome(fn()=>$app->make('probe',['unused'=>['a'=>1]]));
class ThrowingContextApp extends \Illuminate\Foundation\Application {protected function getContextualConcrete($abstract){throw new RuntimeException(json_encode(array_map(static fn($f)=>[$f['class']??null,$f['function']],debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))));}}
$custom=appOf(ThrowingContextApp::class);$custom->instance('probe','live');$results['throwing-context-owner']=outcome(fn()=>$custom->make('probe'));
$app=appOf();$app->instance('probe','one');$app->make('probe');$app->beforeResolving(static function($a,$p,$c){$c->instance('probe','late-global');});$results['global-after-policy']=$app->make('probe');
$app=appOf();$app->instance('deferred-probe','one');$app->make('deferred-probe');$app->setDeferredServices(['deferred-probe'=>DeferredProbeProvider::class]);$results['deferred-map-after-policy']=$app->make('deferred-probe');$app->offsetUnset('deferred-probe');$results['deferred-map-after-unset']=$app->make('deferred-probe');
$app=appOf();$app->instance('probe','live');$app->setState('buildStack',['one','two']);$results['nonempty-build-stack']=outcome(fn()=>$app->make('probe'));
$app=appOf();$app->instance('probe','live');$app->setState('buildStack',new stdClass);$results['opaque-build-stack']=outcome(fn()=>$app->make('probe'));
$app=appOf();$app->instance('probe','live');$app->setState('abstractAliases',['probe'=>['reverse-probe']]);$results['reverse-alias']=outcome(fn()=>$app->make('probe'));
$app=appOf();$app->instance('probe','live');$app->setState('abstractAliases',new stdClass);$results['opaque-reverse-alias']=outcome(fn()=>$app->make('probe'));
$app=appOf();$app->instance('probe','live');$sharedStack=['first','last'];$app->stackReference($sharedStack);$beforePointer=key($sharedStack);$app->make('probe');$results['shared-stack-pointer']=[$beforePointer,key($sharedStack),$app->stackPointer()];
foreach([false,null,0,'0',[]]as$i=>$entry){$app=appOf();$app->instance('probe','live');$app->setState('abstractAliases',['probe'=>$entry]);$results['empty-reverse-entry-'.$i]=outcome(fn()=>$app->make('probe'));}
$results['events']=$GLOBALS['events'];$results['destruct']=$GLOBALS['destruct'];$results['warnings']=$GLOBALS['warnings'];
$policies=$mode==='candidate'?((new ReflectionMethod(\Illuminate\Container\Container::class,'make'))->getStaticVariables()['__elideLivePolicies']??[]):null;
echo json_encode(['framework_version'=>\Illuminate\Foundation\Application::VERSION,'results'=>$results,'policy_acceptance'=>$policies,'container_file'=>(new ReflectionClass(\Illuminate\Container\Container::class))->getFileName(),'runtime_ini'=>array_combine(['opcache.enable_cli','opcache.file_update_protection','opcache.jit','opcache.jit_buffer_size'],array_map(ini_get(...),['opcache.enable_cli','opcache.file_update_protection','opcache.jit','opcache.jit_buffer_size'])),'jit_enabled'=>(opcache_get_status(false)['jit']['enabled']??false),'closure_range'=>[(new ReflectionMethod(\Illuminate\Container\Container::class,'getClosure'))->getStartLine(),(new ReflectionMethod(\Illuminate\Container\Container::class,'getClosure'))->getEndLine()]],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
SOURCE);
    $runtimeIni = array_combine(['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'], array_map(ini_get(...), ['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size']));
    $jit = opcache_get_status(false)['jit']['on'] ?? false;
    $protection = $runtimeIni['opcache.file_update_protection'];
    if ($jit) {
        // Positive activation and generated-branch assertions need cached scripts.
        $runtimeIni['opcache.file_update_protection'] = '0';
    }
    $runtimeFlags = '';
    foreach ($runtimeIni as $name => $value) {
        $runtimeFlags .= ' -d '.escapeshellarg($name.'='.$value);
    }
    $outputs = [];
    $modes = ['native', 'candidate'];
    if ($jit && $compiled) {
        // Repeat all behavior and hook checks with a fresh, uncached generated parent.
        $modes[] = 'fresh';
        if ($protection !== '0' && $protection !== '60') {
            $modes[] = 'configured';
        }
    }
    foreach ($modes as $mode) {
        $workerIni = $runtimeIni;
        $flags = $runtimeFlags;
        if ($mode === 'fresh' || $mode === 'configured') {
            $window = $mode === 'fresh' ? '60' : $protection;
            $workerIni['opcache.file_update_protection'] = $window;
            $flags .= ' -d '.escapeshellarg('opcache.file_update_protection='.$window);
        }
        $command = escapeshellarg(PHP_BINARY).$flags.' '.escapeshellarg($root.'/run.php').' '.($mode === 'native' ? 'native' : 'candidate');
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            throw new RuntimeException('Could not start isolated parity worker.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0 || $stderr !== '') {
            throw new RuntimeException("Parity worker $mode failed ($status) ".$stderr.' '.$stdout);
        }
        $outputs[$mode] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
        if ($outputs[$mode]['framework_version'] !== Application::VERSION) {
            throw new RuntimeException('Parity worker framework version changed.');
        }
        if ($outputs[$mode]['runtime_ini'] !== $workerIni || $outputs[$mode]['jit_enabled'] !== (opcache_get_status(false)['jit']['enabled'] ?? false)) {
            throw new RuntimeException('Parity worker did not inherit OPcache/JIT settings.');
        }
    }
    if ($outputs['native']['results'] !== $outputs['candidate']['results']) {
        throw new RuntimeException('Live instance behavior differs from native.');
    }
    if ($outputs['candidate']['closure_range'] !== [$closure->getStartLine(), $closure->getEndLine()]) {
        throw new RuntimeException('Binding closure coordinates moved.');
    }
    if ($compiled && (($outputs['candidate']['policy_acceptance']['InspectApp'] ?? null) !== true || $outputs['candidate']['container_file'] !== $root.'/.elide/framework/Container.php')) {
        throw new RuntimeException('Live instance candidate did not activate: '.json_encode($outputs['candidate']['policy_acceptance']).' '.$outputs['candidate']['container_file']);
    }
    if ($jit && $compiled) {
        $fresh = $outputs['fresh'];
        if ($fresh['container_file'] !== $native->getFileName() || $fresh['policy_acceptance'] !== []
            || ! $fresh['jit_enabled'] || $fresh['results'] !== $outputs['native']['results']) {
            throw new RuntimeException('Uncached JIT container must retain native resolution and hook behavior.');
        }
        if (isset($outputs['configured'])) {
            $configured = $outputs['configured'];
            $expected = $configured['container_file'] === $native->getFileName() ? $fresh : $outputs['candidate'];
            if ($configured['results'] !== $outputs['native']['results'] || $configured['policy_acceptance'] !== $expected['policy_acceptance']
                || $configured['container_file'] !== $expected['container_file']) {
                throw new RuntimeException('JIT container behavior changed under the configured file protection window.');
            }
        }
        echo "Fresh JIT overlay fell back to native container with matching hook behavior.\n";
    }
    $applicationSource = file_get_contents((new ReflectionClass(Application::class))->getFileName());
    $applicationSource = str_replace('return isset($this->deferredServices[$service]);', '$GLOBALS["unsupportedDeferredChecks"] = ($GLOBALS["unsupportedDeferredChecks"] ?? 0) + 1; return isset($this->deferredServices[$service]);', $applicationSource, $changed);
    if ($changed !== 1) {
        throw new RuntimeException('Unsupported-protocol mutation did not target the native body.');
    }
    Filesystem::write($root.'/UnsupportedApplication.php', $applicationSource);
    Filesystem::write($root.'/unsupported.php', '<?php require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';'.<<<'UNSUPPORTED'
spl_autoload_register(static function($class){if($class==='Illuminate\\Foundation\\Application')require __DIR__.'/UnsupportedApplication.php';},true,true);
$manifest=(new \Elide\Compiler\Compiler)->run(new \Elide\Configuration(__DIR__,output:'.unsupported',passes:['container'],intrinsics:['framework.stock-helpers']));
$fallbacks=array_values(array_filter($manifest['diagnostics'],static fn($entry)=>$entry->pass==='container-live-instances' && $entry->status==='fallback'));
if(count($fallbacks)!==1 || !str_contains($fallbacks[0]->reason,'isDeferredService') || str_contains(file_get_contents(__DIR__.'/.unsupported/framework/Container.php'),'__elideLivePolicies'))throw new RuntimeException('Effectful same-signature protocol was not rejected');
$app=new \Illuminate\Foundation\Application(__DIR__);$app->instance('probe','native');$GLOBALS['unsupportedDeferredChecks']=0;
if($app->make('probe')!=='native' || $GLOBALS['unsupportedDeferredChecks']!==2)throw new RuntimeException('Unsupported native body did not execute');
echo "unsupported native protocol: explicit diagnostic, no prefix, native deferred checks preserved\n";
UNSUPPORTED);
    $process = proc_open(escapeshellarg(PHP_BINARY).$runtimeFlags.' '.escapeshellarg($root.'/unsupported.php'), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Could not start unsupported-protocol worker');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $stderr !== '') {
        throw new RuntimeException('Unsupported-protocol worker failed: '.$stderr.' '.$stdout);
    }
    echo $stdout;
    echo 'live instances ('.Application::VERSION.'): '.count($outputs['native']['results']).' parity cases; '.($compiled ? 'owned overlay active' : 'unsupported native protocol fallback')."\n";
} finally {
    Filesystem::remove($root);
}

require __DIR__.'/container-transients.php';
