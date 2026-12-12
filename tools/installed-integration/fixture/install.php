<?php

declare(strict_types=1);

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: install.php APP_ROOT');
if (! is_file($root.'/bootstrap/app.php') || ! is_file($root.'/vendor/autoload.php')) {
    throw new RuntimeException('A real installed Laravel scaffold is required.');
}
if (! is_dir($root.'/app/ElideProbe')) {
    mkdir($root.'/app/ElideProbe', 0700, true);
}
foreach (glob(__DIR__.'/app/*.php.stub') as $file) {
    copy($file, $root.'/app/ElideProbe/'.substr(basename($file), 0, -5));
}
file_put_contents($root.'/routes/elide-probe.php', <<<'ROUTE'
<?php
\Illuminate\Support\Facades\Route::get('/elide-probe', [\App\ElideProbe\ProbeController::class, 'show']);
ROUTE);

echo json_encode(['installed_fixture' => $root.'/app/ElideProbe'], JSON_THROW_ON_ERROR), PHP_EOL;
