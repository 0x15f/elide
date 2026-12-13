<?php

declare(strict_types=1);

use App\StableWeb\Account;
use App\StableWeb\Member;
use App\StableWeb\Policy;
use App\StableWeb\Scope;
use App\StableWeb\Stage;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Runtime\Artifact;

$root = getcwd();
require $root.'/vendor/autoload.php';

if (! str_starts_with((new ReflectionClass(Compiler::class))->getFileName(), $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Installed package required.');
}

$config = new Configuration(
    $root,
    sources: ['app/StableWeb'],
    output: '.elide-web',
    classes: [Account::class, Member::class, Policy::class, Scope::class, Stage::class],
    passes: ['container', 'methods', 'controllers', 'routes', 'pipelines', 'facades'],
    intrinsics: ['framework.stock-helpers'],
);
$manifest = (new Compiler)->run($config);
Artifact::verify($root.'/.elide-web');
echo json_encode([
    'format' => Compiler::FORMAT,
    'version' => Compiler::VERSION,
    'manifest_sha256' => hash_file('sha256', $root.'/.elide-web/manifest.json'),
    'compiler_sha256' => hash_file('sha256', (new ReflectionClass(Compiler::class))->getFileName()),
], JSON_THROW_ON_ERROR), PHP_EOL;
