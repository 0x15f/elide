<?php

namespace Bench;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use ReflectionMethod;
use RuntimeException;

// This file is outside the compiler's app source roots. Do not autoload an
// unexercised class for the sake of reporting that it has an overlay.
$root = dirname(__DIR__);
$methods = [];
foreach ([
    'attribute' => [Article::class, 'getAttribute'],
    'array' => [Arr::class, 'get'],
    'string' => [Str::class, 'contains'],
    'casts' => [Article::class, 'addCastAttributesToArray'],
    'recursion' => [Article::class, 'withoutRecursion'],
] as $name => [$type, $method]) {
    if (! class_exists($type, false)) {
        throw new RuntimeException('Probe target was not loaded.');
    }
    $reflection = new ReflectionMethod($type, $method);
    $owner = match ($reflection->getDeclaringClass()->getName()) {
        Article::class => 'article',
        Model::class => 'model',
        Arr::class => 'arr',
        Str::class => 'str',
        default => throw new RuntimeException('Unknown method owner.'),
    };
    $file = $reflection->getFileName();
    if (! $file || ! str_starts_with($file, $root.'/')) {
        throw new RuntimeException('Unexpected method source.');
    }
    // Keep all filesystem paths out of the response.
    $methods[$name] = [
        'owner' => $owner,
        'location' => hash('sha256', substr($file, strlen($root) + 1)),
        'sha256' => hash_file('sha256', $file),
    ];
}

return [
    'pid' => getmypid(),
    'generation' => ProbeMiddleware::$generation,
    'count' => ProbeMiddleware::$count,
    'methods' => $methods,
];
