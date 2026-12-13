<?php

declare(strict_types=1);

namespace Elide\Runtime;

use ReflectionException;
use ReflectionProperty;

/** Inspect declaration storage without invoking an unset model property's magic. */
final class ModelAttributeStorage
{
    private static array $properties = [];

    public static function initialized(object $model): bool
    {
        $properties = self::$properties[$model::class] ??= self::properties($model::class);

        return $properties !== null
            && $properties[0]->isInitialized($model)
            && $properties[1]->isInitialized($model)
            && $properties[2]->isInitialized($model)
            && $properties[3]->isInitialized($model)
            && $properties[4]->isInitialized($model)
            && $properties[5]->isInitialized($model)
            && $properties[6]->isInitialized($model);
    }

    private static function properties(string $class): ?array
    {
        $properties = [];
        try {
            foreach (['attributes', 'classCastCache', 'attributeCastCache', 'casts', 'incrementing', 'primaryKey', 'keyType'] as $name) {
                $property = new ReflectionProperty($class, $name);
                if ($property->isStatic()) {
                    return null;
                }
                $properties[] = $property;
            }
        } catch (ReflectionException) {
            return null;
        }

        return $properties;
    }
}
