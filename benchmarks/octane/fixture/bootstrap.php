<?php

use Bench\FeedController;
use Bench\FrameworkController;
use Bench\HealthController;
use Bench\ItemController;
use Bench\ProbeMiddleware;
use Bench\Provider;
use Elide\Laravel\Bootstrap;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Laravel\Octane\OctaneServiceProvider;

$root = dirname(__DIR__);
$type = Application::class;
if (getenv('BENCH_ARM') === 'elide') {
    $type = Bootstrap::application($root);
}

return $type::configure(basePath: $root)->withProviders([OctaneServiceProvider::class, Provider::class])->withRouting(using: static function () {
    Route::get('/bench/health', HealthController::class);
    Route::get('/bench/feed', FeedController::class);
    Route::get('/bench/item/{id}', ItemController::class);
    Route::post('/bench/framework', FrameworkController::class);
})->withMiddleware(static function ($m) {
    $m->append(ProbeMiddleware::class);
    $m->validateCsrfTokens(except: ['bench/*']);
})->withExceptions()->create();
