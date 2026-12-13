<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Source\Syntax;
use PhpParser\Node\Stmt\ClassMethod;
use ReflectionClass;

/** Build live placeholder needles once while retaining native recursive array copies. */
final class ValidationPlaceholderRecipe
{
    public static function supported(): bool
    {
        if (! class_exists('Illuminate\\Validation\\Validator')) {
            return false;
        }
        $class = new ReflectionClass('Illuminate\\Validation\\Validator');
        if (! ValidationState::plain($class) || ! $class->hasProperty('placeholderHash')) {
            return false;
        }
        $file = $class->getFileName();
        if ($file === false || ! is_file($file)) {
            return false;
        }
        // Native typed helper calls reject integer keys in a strict SDK file.
        if (Syntax::strictTypes($file)) {
            return false;
        }
        foreach ([
            'replacePlaceholders' => <<<'SOURCE'
protected function replacePlaceholders($data) {
    $originalData = [];
    foreach ($data as $key => $value) {
        $originalData[$this->replacePlaceholderInString($key)] = is_array($value)
            ? $this->replacePlaceholders($value) : $value;
    }
    return $originalData;
}
SOURCE,
            'replacePlaceholderInString' => <<<'SOURCE'
protected function replacePlaceholderInString(string $value) {
    return str_replace(['__dot__'.static::$placeholderHash, '__asterisk__'.static::$placeholderHash], ['.', '*'], $value);
}
SOURCE,
        ] as $name => $recipe) {
            if (! $class->hasMethod($name) || ! NativeExecutionPolicy::method($class->getMethod($name)) || ($file = $class->getMethod($name)->getFileName()) === false || ! is_file($file)) {
                return false;
            }
            if (! NativeMethod::matches(NativeMethod::read($class->getName(), $name), $recipe)) {
                return false;
            }
        }

        return true;
    }

    /** Prepend these statements to native replacePlaceholders(). */
    public static function prefix(): ClassMethod
    {
        return GeneratedSyntax::method(<<<'SOURCE'
protected function replacePlaceholders($data)
{
    static $__elide_placeholderHelpers;
    if ($__elide_placeholderHelpers === null) {
        $__elide_placeholderHelpers = true;
        foreach (['get_class', 'is_string', 'is_array', 'function_exists', 'strpos', 'str_replace'] as $__elide_native) {
            try { if (!(new \ReflectionFunction($__elide_native))->isInternal()) { $__elide_placeholderHelpers = false; break; } }
            catch (\ReflectionException) { $__elide_placeholderHelpers = false; break; }
        }
    }
    if ($__elide_placeholderHelpers && \get_class($this) === self::class && \is_array($data) && isset(static::$placeholderHash) && \is_string(static::$placeholderHash)
        && !\function_exists('Illuminate\\Validation\\str_replace') && !\function_exists('Illuminate\\Validation\\is_array')) {
        return $this->__elide_replacePlaceholders($data, ['__dot__'.static::$placeholderHash, '__asterisk__'.static::$placeholderHash]);
    }
}
SOURCE);
    }

    /** Append this private helper only when the source protocol is supported. */
    public static function helper(): ClassMethod
    {
        return GeneratedSyntax::method(<<<'SOURCE'
private function __elide_replacePlaceholders(array $data, array $needles)
{
    $result = [];
    foreach ($data as $key => $value) {
        // Even an empty hash leaves seven bytes in "__dot__". Integer keys
        // and shorter strings cannot contain either placeholder.
        $result[isset($key[6]) && \strpos($key, '_') !== false ? \str_replace($needles, ['.', '*'], (string) $key) : $key] = \is_array($value)
            ? $this->__elide_replacePlaceholders($value, $needles)
            : $value;
    }
    return $result;
}
SOURCE);
    }
}
