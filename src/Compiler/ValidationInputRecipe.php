<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Source\Syntax;
use PhpParser\Node\Stmt\ClassMethod;
use ReflectionClass;

/** Preserve native recursive copies while avoiding replacement setup for plain keys. */
final class ValidationInputRecipe
{
    public static function supported(): bool
    {
        $class = new ReflectionClass('Illuminate\\Validation\\Validator');
        $file = $class->getFileName();
        if (! ValidationState::plain($class) || ! $class->hasProperty('placeholderHash') || $file === false || Syntax::strictTypes($file) || $class->hasMethod('__elide_parseData')) {
            return false;
        }

        return NativeExecutionPolicy::method($class->getMethod('parseData')) && NativeMethod::matches(NativeMethod::read($class->getName(), 'parseData'), <<<'SOURCE'
public function parseData(array $data) {
    $newData = [];
    foreach ($data as $key => $value) {
        if (is_array($value)) { $value = $this->parseData($value); }
        $key = str_replace(['.', '*'], ['__dot__'.static::$placeholderHash, '__asterisk__'.static::$placeholderHash], $key);
        $newData[$key] = $value;
    }
    return $newData;
}
SOURCE);
    }

    public static function prefix(): ClassMethod
    {
        return GeneratedSyntax::method(<<<'SOURCE'
public function parseData(array $data) {
    static $__elide_inputHelpers;
    if ($__elide_inputHelpers === null) {
        $__elide_inputHelpers = true;
        foreach (['get_class', 'is_string', 'is_array', 'function_exists', 'strpbrk', 'str_replace'] as $__elide_native) {
            try { if (!(new \ReflectionFunction($__elide_native))->isInternal()) { $__elide_inputHelpers = false; break; } }
            catch (\ReflectionException) { $__elide_inputHelpers = false; break; }
        }
    }
    if ($__elide_inputHelpers && \get_class($this) === self::class && isset(static::$placeholderHash) && \is_string(static::$placeholderHash)
        && !\function_exists('Illuminate\\Validation\\is_array') && !\function_exists('Illuminate\\Validation\\str_replace')) {
        return $this->__elide_parseData($data, ['__dot__'.static::$placeholderHash, '__asterisk__'.static::$placeholderHash]);
    }
}
SOURCE);
    }

    public static function helper(): ClassMethod
    {
        return GeneratedSyntax::method(<<<'SOURCE'
private function __elide_parseData(array $data, array $replacements) {
    $result = [];
    foreach ($data as $key => $value) {
        if (\is_array($value)) { $value = $this->__elide_parseData($value, $replacements); }
        if (\is_string($key) && \strpbrk($key, '.*') !== false) {
            $key = \str_replace(['.', '*'], $replacements, $key);
        }
        $result[$key] = $value;
    }
    return $result;
}
SOURCE);
    }
}
