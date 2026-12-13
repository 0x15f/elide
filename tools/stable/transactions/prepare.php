<?php

declare(strict_types=1);

use App\ElideTransactions\Changed;
use App\ElideTransactions\Committed;
use App\ElideTransactions\CommittedListener;
use App\ElideTransactions\DeferredListener;
use App\ElideTransactions\ImmediateListener;
use App\ElideTransactions\QueuedListener;
use App\ElideTransactions\Work;
use Elide\Compiler\Compiler;
use Elide\Configuration;
use Elide\Runtime\Artifact;

$root = getcwd();
require $root.'/vendor/autoload.php';
require $root.'/app/ElideTransactions/Fixture.php';

if (! str_starts_with((new ReflectionClass(Compiler::class))->getFileName(), $root.'/vendor/0x15f/elide/')) {
    throw new RuntimeException('Installed Elide compiler required');
}
$config = new Configuration(
    $root,
    sources: ['app/ElideTransactions'],
    output: '.elide-transactions',
    classes: [
        Changed::class, Committed::class, ImmediateListener::class, DeferredListener::class,
        QueuedListener::class, CommittedListener::class, Work::class,
    ],
    passes: ['container', 'methods', 'pipelines', 'events', 'jobs'],
    intrinsics: ['framework.stock-helpers'],
);
$manifest = (new Compiler)->run($config);
Artifact::verify($root.'/.elide-transactions');
echo json_encode([
    'format' => Compiler::FORMAT,
    'version' => Compiler::VERSION,
    'manifest_sha256' => hash_file('sha256', $root.'/.elide-transactions/manifest.json'),
    'build_sha256' => hash_file('sha256', $root.'/.elide-transactions/.elide-build'),
    'artifacts' => $manifest['artifacts'],
], JSON_THROW_ON_ERROR), PHP_EOL;
