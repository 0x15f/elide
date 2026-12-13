<?php

declare(strict_types=1);

use Bench\AliasMiddleware;
use Bench\SplitMiddleware;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Facade;

require 'vendor/autoload.php';

$compiled = $argv[1] === 'compiled';
if ($compiled) {
    require '.elide/autoload.php';
}

$manifest = json_decode(file_get_contents('.elide/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
$owners = [];
foreach ([
    'Container' => [Container::class, 'resolve', 'Container/Container.php'],
    'Facade' => [Facade::class, '__callStatic', 'Support/Facades/Facade.php'],
] as $name => [$class, $method, $native]) {
    $file = (new ReflectionMethod($class, $method))->getFileName();
    $key = 'framework/'.$name.'.php';
    $generated = $compiled && isset($manifest['artifacts'][$key]);
    $expected = $generated ? '.elide/'.$key : 'vendor/laravel/framework/src/Illuminate/'.$native;
    if ($file !== realpath($expected) || ($generated && hash_file('sha256', $file) !== $manifest['artifacts'][$key])) {
        throw new RuntimeException('Unexpected method owner.');
    }
    $owners[$name] = $generated ? 'generated' : 'native';
}

$observations = [];
foreach (['first', 'second'] as $id) {
    Facade::setFacadeApplication(new Container);
    Facade::clearResolvedInstances();
    $request = Request::create('/bench/lifecycle/alias');
    $request->headers->set('X-Bench-Request', $id);
    $response = (new AliasMiddleware)->handle($request, static fn ($r) => (new SplitMiddleware)->handle($r, static fn () => new Response('ok')));
    $observations[] = [
        'alias' => $response->headers->get('X-Bench-Alias'),
        'split' => $response->headers->get('X-Bench-Split'),
    ];
}
echo json_encode(['owners' => $owners, 'observations' => $observations], JSON_THROW_ON_ERROR);
