<?php
$root = realpath($argv[1]); require $root.'/vendor/autoload.php'; require $argv[2];
$config = new \Elide\Configuration($root, output: '.elide-stock', passes: ['container','methods','controllers','routes','pipelines','events','jobs','validators','graphs'], intrinsics: ['framework.stock-helpers','http.middleware']);
\Elide\Project::load($config, false);$metadata = new \Illuminate\Container\Container;$metadata->bind('ApplicationBenchmark\\Port','ApplicationBenchmark\\Leaf');
(new \Elide\Compiler\Compiler)->run($config, application: $metadata);
echo json_encode(['compiled'=>true],JSON_THROW_ON_ERROR);
