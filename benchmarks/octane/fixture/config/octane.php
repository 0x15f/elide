<?php

$c = require __DIR__.'/../vendor/laravel/octane/config/octane.php';
$c['server'] = 'swoole';
$c['swoole']['clear_opcache'] = false;

return $c;
