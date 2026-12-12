<?php

declare(strict_types=1);

$root = realpath($argv[1] ?? '') ?: throw new RuntimeException('Usage: install.php APP_ROOT');
if (! is_file($root.'/bootstrap/app.php') || ! is_file($root.'/vendor/autoload.php')) {
    throw new RuntimeException('Installed scaffold required');
}
if (! is_dir($root.'/app/ElideEventsJobs')) {
    mkdir($root.'/app/ElideEventsJobs', 0700, true);
}
copy(__DIR__.'/app/Fixture.php.stub', $root.'/app/ElideEventsJobs/Fixture.php');
echo json_encode(['fixture' => 'App\\ElideEventsJobs'], JSON_THROW_ON_ERROR), PHP_EOL;
