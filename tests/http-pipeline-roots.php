<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Elide\Compiler\Compiler;
use Elide\Compiler\HttpRoots;
use Elide\Configuration;
use Elide\Support\Filesystem;
use Illuminate\Foundation\Application;

function httpPipelineChild(string $script, string ...$arguments): array
{
    $command = [PHP_BINARY, '-d', 'post_max_size=8M'];
    foreach (['opcache.enable_cli', 'opcache.file_update_protection', 'opcache.jit', 'opcache.jit_buffer_size'] as $option) {
        $command = [...$command, '-d', $option.'='.ini_get($option)];
    }
    $process = proc_open([...$command, $script, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $output, $error];
}

$roots = HttpRoots::classes();
if ($roots === []) {
    throw new RuntimeException('Installed maintained Laravel default middleware roots were not discovered.');
}
$root = sys_get_temp_dir().'/elide-http-pipeline-roots-'.bin2hex(random_bytes(6));
mkdir($root, 0700);
try {
    foreach (['app', 'vendor', 'bootstrap/cache', 'storage/framework/views', 'storage/logs'] as $directory) {
        mkdir($root.'/'.$directory, 0700, true);
    }
    Filesystem::write($root.'/composer.json', '{"name":"synthetic/http-pipeline-roots"}');
    Filesystem::write($root.'/vendor/autoload.php', '<?php require_once '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';');
    (new Compiler)->run(new Configuration($root, output: '.without-roots', passes: ['container', 'pipelines'], intrinsics: ['framework.stock-helpers']));
    if (is_file($root.'/.without-roots/PipelinePlans.php')) {
        throw new RuntimeException('HTTP middleware pipeline roots unexpectedly expanded without opt-in.');
    }
    (new Compiler)->run(new Configuration($root, passes: ['container', 'pipelines'], intrinsics: ['http.middleware', 'framework.stock-helpers']));
    if (! is_file($root.'/.elide/PipelinePlans.php')) {
        throw new RuntimeException('Opt-in HTTP middleware pipeline plans were not emitted.');
    }
    foreach (['Arr', 'Str'] as $helper) {
        if (in_array(Application::VERSION, ['12.77.0', '13.46.0'], true)
            && ! is_file($root.'/.elide/framework/'.$helper.'.php')) {
            throw new RuntimeException('Missing reviewed support overlay for '.$helper);
        }
        if (is_file($root.'/.without-roots/framework/'.$helper.'.php')) {
            throw new RuntimeException('Support helpers require the HTTP opt-in.');
        }
    }
    foreach (['cold', 'preload', 'shadow'] as $scenario) {
        $support = __DIR__.'/support/http-support-builtins.php';
        [$nativeCode, $native, $nativeError] = httpPipelineChild($support, $root, 'native', $scenario);
        [$compiledCode, $compiled, $compiledError] = httpPipelineChild($support, $root, 'compiled', $scenario);
        if ($nativeCode || $compiledCode || $nativeError !== '' || $compiledError !== '' || $native === '' || $native !== $compiled) {
            throw new RuntimeException('Support predicate parity failed for '.$scenario.' '.$nativeError.$compiledError);
        }
    }
    $plans = file_get_contents($root.'/.elide/PipelinePlans.php');
    foreach ($roots as $class) {
        if (! str_contains($plans, var_export($class, true))) {
            throw new RuntimeException('Discovered HTTP middleware pipeline plan omitted: '.$class);
        }
    }
    Filesystem::write($root.'/run.php', '<?php const HTTP_PIPELINE_ROOTS = '.var_export($roots, true).'; ?>'.<<<'SOURCE'
<?php
require __DIR__.'/vendor/autoload.php';
$compiled=$argv[1]==='compiled';
$substitute=($argv[2]??'normal')==='substituted';
if ($compiled) require __DIR__.'/.elide/autoload.php';
if ($substitute) eval('namespace Illuminate\\Foundation\\Http\\Middleware; class TrimStrings { public function handle($r,$n) { $r->attributes->set("substitute",true); return $n($r); } }');
class CustomTrim extends \Illuminate\Foundation\Http\Middleware\TrimStrings {
 public function handle($r,$n) { $GLOBALS['events'][]='custom'; return parent::handle($r,$n); }
}
class MissingHandle { public function __call($n,$args) { return 'magic'; } }
$container=new \Illuminate\Container\Container;
\Illuminate\Container\Container::setInstance($container);
$results=[];
$run=function($label,$pipes,$uri='/ok',$server=[]) use ($container,&$results) {
 $GLOBALS['events']=[];
 $request=\Illuminate\Http\Request::create($uri,'POST',['name'=>'  value  ','blank'=>'  ','nested'=>['blank'=>'','value'=>' x ']],[],[],$server);
 try {
  $value=(new \Illuminate\Pipeline\Pipeline($container))->send($request)->through($pipes)->then(function($r) { $GLOBALS['events'][]='destination'; return ['input'=>$r->all(),'attributes'=>$r->attributes->all()]; });
  $error=null;
 } catch (\Throwable $e) { $value=null; $error=[$e::class,$e->getMessage()]; }
 $results[$label]=[$value,$error,$GLOBALS['events']];
};
$trim=\Illuminate\Foundation\Http\Middleware\TrimStrings::class;
$convert=\Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class;
$path=\Illuminate\Http\Middleware\ValidatePathEncoding::class;
$size=\Illuminate\Http\Middleware\ValidatePostSize::class;
$bodyPipes=[$size,$trim,$convert];
if(in_array($path,HTTP_PIPELINE_ROOTS,true)) array_unshift($bodyPipes,$path);
$run('body',$bodyPipes);
$run('object',[new $trim,new $convert]);
$run('parameterized',[$trim.':ignored',$convert]);
if(in_array($path,HTTP_PIPELINE_ROOTS,true)) $run('invalid_encoding',[$path],'/bad%FF');
$run('post_too_large',[$size],'/ok',['CONTENT_LENGTH'=>PHP_INT_MAX]);
$container->bind($trim,fn()=>new CustomTrim);
$run('bound_subclass',[$trim,$convert]);
$container->bind($trim,fn()=>new $trim);
$run('rebound_native',[$trim,$convert]);
if (!$substitute) {
 $trim::except(['name']);
 $run('live_except',[$trim,$convert]);
 $trim::flushState();
 $run('flushed_except',[$trim,$convert]);
}
$container->bind($trim,fn()=>new MissingHandle);
$run('bound_missing',[$trim]);
$container->bind($trim,fn()=>42);
$run('bound_scalar',[$trim]);
if ($compiled) {
 $accepted=\Elide\Generated\PipelinePlans::$accepted[$trim]??null;
 if ($accepted!==!$substitute) throw new RuntimeException('Unexpected class proof for TrimStrings: '.json_encode($accepted));
 if ((\Elide\Generated\PipelinePlans::$accepted[\Illuminate\Pipeline\Pipeline::class]??null)!==true) throw new RuntimeException('Native pipeline definition did not activate.');
 if($substitute) {
  try { \Elide\Runtime\Artifact::verify(__DIR__.'/.elide'); throw new RuntimeException('Late source substitution unexpectedly verified.'); }
  catch(RuntimeException $error) { if($error->getMessage()!=='Build metadata dependency cannot be located.') throw $error; }
 } else { \Elide\Runtime\Artifact::verify(__DIR__.'/.elide'); }
}
echo json_encode($results,JSON_THROW_ON_ERROR),"\n";

SOURCE);
    foreach (['normal', 'substituted'] as $mode) {
        [$nativeCode, $native, $nativeError] = httpPipelineChild($root.'/run.php', 'native', $mode);
        [$compiledCode, $compiled, $compiledError] = httpPipelineChild($root.'/run.php', 'compiled', $mode);
        if ($nativeCode !== 0 || $compiledCode !== 0 || $nativeError !== '' || $compiledError !== '' || $native !== $compiled) {
            throw new RuntimeException('HTTP middleware body/source parity failed: '.$mode.' '.$nativeError.$compiledError.' native='.$native.' compiled='.$compiled);
        }
    }
    Filesystem::write($root.'/maintenance.php', '<?php const HTTP_PIPELINE_ROOTS = '.var_export($roots, true).'; ?>'.<<<'MAINTENANCE'
<?php
require __DIR__.'/vendor/autoload.php';
$compiled=$argv[1]==='compiled';
if($compiled) require __DIR__.'/.elide/autoload.php';
$app=\Illuminate\Foundation\Application::configure(basePath:__DIR__)
 ->withRouting(using:static function(){\Illuminate\Support\Facades\Route::get('/ok',static fn()=>'available');})
 ->withMiddleware(static function(\Illuminate\Foundation\Configuration\Middleware $middleware){})
 ->withExceptions(static function(\Illuminate\Foundation\Configuration\Exceptions $exceptions){})
 ->create();
$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
$results=[];
$check=static function(string $label,int $expected) use($app,$kernel,&$results) {
 $request=\Illuminate\Http\Request::create('/ok','GET',server:['HTTP_ACCEPT'=>'application/json']);
 $response=$kernel->handle($request);$kernel->terminate($request,$response);$app->forgetScopedInstances();
 if($response->getStatusCode()!==$expected) throw new RuntimeException('Unexpected live maintenance status: '.$label.' '.$response->getStatusCode());
 $results[$label]=[$response->getStatusCode(),$response->getContent()];
};
$check('initial',200);
$maintenance=$app->maintenanceMode();
$original=$app->storagePath();
try {
 $maintenance->activate(['status'=>503]);$check('down',503);
 $maintenance->deactivate();$check('up',200);
 $app->useStoragePath(__DIR__.'/alternate-storage');
 if(!is_dir($app->storagePath('framework')))mkdir($app->storagePath('framework'),0700,true);
 $maintenance->activate(['status'=>503]);$check('moved-down',503);
 $maintenance->deactivate();$app->useStoragePath($original);$check('moved-up',200);
} finally {
 $maintenance->deactivate();$app->useStoragePath($original);
}
if($compiled) {
 $actual=array_keys(\Elide\Generated\PipelinePlans::PIPES);sort($actual);$expected=HTTP_PIPELINE_ROOTS;sort($expected);
 if($actual!==$expected)throw new RuntimeException('Activated HTTP pipeline root plans do not match installed SDK discovery.');
 foreach(HTTP_PIPELINE_ROOTS as $class) {
  class_exists($class);
  if(!\Elide\Runtime\DefinitionPlan::accepts($class,\Elide\Generated\PipelinePlans::PIPES[$class]))throw new RuntimeException('Actual SDK middleware definition rejected: '.$class);
 }
 if((\Elide\Generated\PipelinePlans::$accepted[\Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::class]??null)!==true)throw new RuntimeException('Real HTTP maintenance middleware did not activate the root plan.');
 \Elide\Runtime\Artifact::verify(__DIR__.'/.elide');
}
echo json_encode($results,JSON_THROW_ON_ERROR),"\n";

MAINTENANCE);
    [$nativeCode, $native, $nativeError] = httpPipelineChild($root.'/maintenance.php', 'native');
    [$compiledCode, $compiled, $compiledError] = httpPipelineChild($root.'/maintenance.php', 'compiled');
    if ($nativeCode !== 0 || $compiledCode !== 0 || $nativeError !== '' || $compiledError !== '' || $native !== $compiled) {
        throw new RuntimeException('Live HTTP maintenance parity failed: '.$nativeError.$compiledError.' native='.$native.' compiled='.$compiled);
    }
} finally {
    Filesystem::remove($root);
}
echo "PASS: discovered HTTP pipeline plans, real middleware bodies, native/source fallbacks, live bindings/state and maintenance storage paths.\n";

require __DIR__.'/cors-paths.php';
require __DIR__.'/kernel-termination.php';
require __DIR__.'/deferred-callbacks.php';
require __DIR__.'/request-cleanup.php';
