<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

[, $root, $arm, $scenario] = $argv;
$root = realpath($root);
require $root.'/vendor/autoload.php';
if ($scenario === 'preload') {
    class_exists(Arr::class);
    class_exists(Str::class);
}
if ($arm === 'compiled') {
    require $root.'/.elide/autoload.php';
}
$GLOBALS['effects'] = [];
if ($scenario === 'shadow') {
    eval('namespace Illuminate\\Support; function is_null($input) { $GLOBALS["effects"][] = "null"; return \\is_null($input); }');
}
foreach ([Arr::class => 'get', Str::class => 'contains'] as $class => $method) {
    $type = new ReflectionClass($class);
    $file = $root.'/.elide/framework/'.$type->getShortName().'.php';
    $expected = $arm === 'compiled' && $scenario === 'cold' && is_file($file);
    if (($type->getFileName() === $file) !== $expected) {
        throw new RuntimeException('Unexpected support helper owner: '.$class);
    }
    $rows[] = [$type->getMethod($method)->getStartLine(), $type->getMethod($method)->getEndLine()];
}
class CustomLookup extends Arr
{
    public static function exists($array, $key)
    {
        $GLOBALS['effects'][] = 'custom';

        return false;
    }
}
$default = static function () {
    $GLOBALS['effects'][] = 'default';

    return 'fallback';
};
$input = ['a.b' => null, 'a' => ['b' => 7, 'c' => 8], '0' => 1, '01' => false, '' => 'empty'];
foreach ([$input, new ArrayObject($input)] as $data) {
    foreach (['a', 'a.b', 'a.c', '', 0, '0', '01', null, 0.0, 'missing'] as $key) {
        $rows[] = [Arr::get($data, $key, $default), $data instanceof ArrayObject && $key === null ? null : Arr::exists($data, $key)];
    }
}
$rows[] = CustomLookup::get($input, 'a', $default);
Arr::macro('lookup', static fn ($value) => Arr::wrap($value));
$rows[] = Arr::lookup('macro');
try {
    Arr::exists([], new stdClass);
} catch (Throwable $error) {
    $rows[] = [$error::class, $error->getMessage(), $error->getLine(), array_column($error->getTrace(), 'function')];
}
foreach ([null, '', '0', 'Example', "a\0b"] as $string) {
    foreach (['', '0', 'Ex', 'ex', "\0", ['X', 'a'], new ArrayIterator(['am'])] as $needle) {
        $rows[] = [Str::contains($string, $needle), Str::contains($string, $needle, true), Str::startsWith($string, $needle)];
    }
}
if ($scenario === 'shadow' && ! in_array('null', $GLOBALS['effects'], true)) {
    throw new RuntimeException('Namespaced helper was not invoked.');
}
echo json_encode([$rows, $GLOBALS['effects']], JSON_THROW_ON_ERROR);
