<?php

declare(strict_types=1);

namespace Elide\Runtime;

use ReflectionClass;
use ReflectionMethod;

/** Loaded class definitions are immutable; resolving their services remains dynamic. */
final class RouteParameters
{
    private static array $enums = [];

    public static function stock(object $dispatcher, array $expected): bool
    {
        if (! (new ReflectionClass('Illuminate\\Container\\Container'))->hasMethod('fireAfterResolvingAttributeCallbacks')) {
            return false;
        }
        if (! DefinitionPlan::accepts('Illuminate\\Routing\\ControllerDispatcher', $expected)) {
            return false;
        }
        foreach (['resolveMethodDependencies', 'transformDependency', 'alreadyInParameters', 'spliceIntoParameters'] as $method) {
            if ((new ReflectionMethod($dispatcher, $method))->getDeclaringClass()->getName() !== 'Illuminate\\Routing\\ControllerDispatcher') {
                return false;
            }
        }

        return true;
    }

    public static function stockHelpers(): bool
    {
        try {
            foreach (['function_exists', 'class_exists', 'is_null', 'is_array', 'array_find_key'] as $name) {
                if (! (new \ReflectionFunction($name))->isInternal()) {
                    return false;
                }
            }
        } catch (\ReflectionException) {
            return false;
        }
        if (\function_exists('Illuminate\\Routing\\is_null') || \function_exists('Illuminate\\Support\\value')) {
            return false;
        }
        foreach (['is_null', 'is_array', 'array_find_key'] as $name) {
            if (\function_exists('Illuminate\\Support\\'.$name)) {
                return false;
            }
        }

        return true;
    }

    /** A cold Arr must autoload at its original call site. Retry the proof on a later dispatch. */
    public static function canScan(array $plan): ?bool
    {
        if (! self::stockHelpers() || ! \function_exists('value')) {
            return false;
        }
        if (! \class_exists('Illuminate\\Support\\Arr', false)) {
            return null;
        }
        if (! DefinitionPlan::accepts('Illuminate\\Support\\Arr', $plan['arr'])) {
            return false;
        }
        $helper = new \ReflectionFunction('value');
        $expected = $plan['value'];
        $path = isset($expected['project']) ? \constant('Elide\\Generated\\PROJECT_ROOT').'/'.$expected['project'] : $expected['external'];

        return $helper->getFileName() === $path
            && $helper->getStartLine() === $expected['start'] && $helper->getEndLine() === $expected['end'];
    }

    public static function isEnum(string $class): bool
    {
        return self::$enums[$class] ??= (new ReflectionClass($class))->isEnum();
    }
}
