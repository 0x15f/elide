<?php

use Laravel\Octane\Swoole\SwooleExtension;
use Laravel\Octane\Tables\TableFactory;
use Swoole\Table;

require getcwd().'/apps/rawdog/vendor/autoload.php';

$extension = getenv('OCTANE_EXTENSION') ?: 'swoole';
[$version, $other] = match ($extension) {
    'swoole' => ['6.3.1', 'openswoole'],
    'openswoole' => ['26.11.1', 'swoole'],
};
if (phpversion($extension) !== $version || extension_loaded($other) || ! (new SwooleExtension)->isInstalled()) {
    throw new RuntimeException('Expected exactly the selected Octane extension.');
}
foreach (['Swoole\\Http\\Server', 'Swoole\\Http\\Request', 'Swoole\\Http\\Response', 'Swoole\\Table', 'Swoole\\Timer', 'Swoole\\Process'] as $class) {
    if (! class_exists($class, false) || (new ReflectionClass($class))->getExtensionName() !== $extension) {
        throw new RuntimeException('Expected a native Octane class or alias for '.$class);
    }
}
foreach (['SWOOLE_SOCK_TCP', 'SWOOLE_PROCESS', 'SWOOLE_LOG_ERROR'] as $constant) {
    if (! defined($constant)) {
        throw new RuntimeException('Missing Octane constant '.$constant);
    }
}
if ((new ReflectionClass(Table::class))->isFinal()) {
    throw new RuntimeException('Octane requires an extendable Swoole table.');
}
$table = TableFactory::make(64);
if (! $table->column('check', Table::TYPE_STRING, 8)
    || ! $table->create() || ! $table->set('key', ['check' => 'ok'])
    || $table->get('key', 'check') !== 'ok') {
    throw new RuntimeException('Octane table check failed.');
}
$table->destroy();
echo json_encode(['extension' => $extension, 'version' => $version, 'table' => $table::class], JSON_THROW_ON_ERROR)."\n";
