<?php

declare(strict_types=1);

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('APP_ROOT required');
if (! is_file($root.'/vendor/autoload.php') || ! is_file($root.'/bootstrap/app.php')) {
    throw new RuntimeException('Installed scaffold required');
}
$target = $root.'/app/ElideCompat';
if (file_exists($target)) {
    throw new RuntimeException('Refuse replace extension');
}
mkdir($target, 0700, true);
foreach (glob(__DIR__.'/app/*.php.stub') as $file) {
    copy($file, $target.'/'.substr(basename($file), 0, -5));
}
file_put_contents($root.'/routes/elide-compat.php', <<<'ROUTES'
<?php
use App\ElideCompat\CompatController;
use Illuminate\Support\Facades\Route;
Route::middleware(['api', 'auth:probe', 'can:view,record'])->get('/compat/secure/{record}', [CompatController::class, 'secure']);
Route::middleware('api')->post('/compat/input', [CompatController::class, 'submit']);
Route::middleware('api')->get('/compat/attribute/{record}', [CompatController::class, 'attributed']);
ROUTES);
echo json_encode(['fixture' => 'App\\ElideCompat'], JSON_THROW_ON_ERROR), PHP_EOL;
