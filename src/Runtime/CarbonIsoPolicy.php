<?php

declare(strict_types=1);

namespace Elide\Runtime;

use ReflectionClass;

final class CarbonIsoPolicy
{
    public const NUMERIC_METHODS = ['isoFormat' => 'date', 'getIsoUnits' => 'date', 'getPaddedUnit' => 'date', '__get' => 'date', 'get' => 'date', 'rawFormat' => 'converter', 'getOffsetString' => 'date', 'floorZeroPad' => 'date'];

    public const CLASS_BASES = ['Carbon\\Carbon' => 'Carbon\\Carbon', 'Carbon\\CarbonImmutable' => 'Carbon\\CarbonImmutable', 'Illuminate\\Support\\Carbon' => 'Carbon\\Carbon'];

    public const ISO_PATTERN = '(O[YMDHhms]|[Hh]mm(ss)?|Mo|MM?M?M?|Do|DDDo|DD?D?D?|ddd?d?|do?|w[o|w]?|W[o|W]?|Qo?|YYYYYY|YYYYY|YYYY|YY?|N{1,5}|yo|y{1,4}|g{1,5}|G{1,5}|e|E|a|A|hh?|HH?|kk?|mm?|ss?|S{1,9}|x|X|zz?|ZZ?)';

    /** Class/source identities and immutable actual member ownership, never date state. */
    public static function accepts(string $class, array $definitions, array $files = []): bool
    {
        if (! isset(self::CLASS_BASES[$class], $files['date'], $files['converter']) || ! \is_string($files['date']) || ! \is_string($files['converter'])) {
            return false;
        }
        foreach (['mb_internal_encoding', 'mb_strlen', 'mb_substr', 'preg_match', 'array_key_last', 'array_pop', 'str_pad', 'abs', 'is_numeric', 'floor', 'get_object_vars', 'defined', 'strpos', 'substr'] as $helper) {
            if (! \function_exists($helper) || ! (new \ReflectionFunction($helper))->isInternal()) {
                return false;
            }
        }
        if (! \class_exists('Carbon\\Unit', false) || ! DefinitionPlan::accepts('Carbon\\Unit', $definitions)
            || ! DefinitionPlan::accepts($class, $definitions)) {
            return false;
        }
        $reflection = new ReflectionClass($class);
        $base = self::CLASS_BASES[$class];
        $parent = $base === 'Carbon\\Carbon' ? 'DateTime' : 'DateTimeImmutable';
        foreach (self::NUMERIC_METHODS as $name => $source) {
            $method = $reflection->getMethod($name);
            if ($method->getDeclaringClass()->getName() !== $base || $method->getFileName() !== DefinitionPlan::frameworkFile($files[$source])) {
                return false;
            }
        }
        foreach (['getTimestamp', 'getOffset'] as $name) {
            $method = $reflection->getMethod($name);
            if (! $method->isInternal() || $method->getDeclaringClass()->getName() !== $parent) {
                return false;
            }
        }
        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if (! $property->isStatic()) {
                return false;
            }
        }
        foreach (['year', 'second', 'micro'] as $property) {
            if ($reflection->hasProperty($property)) {
                return false;
            }
        }
        foreach (['SECONDS_PER_MINUTE', 'MINUTES_PER_HOUR'] as $name) {
            if (! self::constant($reflection, $name, 'Carbon\\Constants\\UnitValue', 60, $definitions)) {
                return false;
            }
        }

        return self::constant(new ReflectionClass('Carbon\\CarbonInterface'), 'ISO_FORMAT_REGEXP', 'Carbon\\Constants\\Format', self::ISO_PATTERN, $definitions);
    }

    /** Never evaluate an unproven constant expression: getValue() can autoload user code. */
    private static function constant(ReflectionClass $class, string $name, string $owner, int|string $value, array $definitions): bool
    {
        $constant = $class->getReflectionConstant($name);

        return $constant !== false && $constant->getDeclaringClass()->getName() === $owner
            && DefinitionPlan::accepts($owner, $definitions) && $constant->getValue() === $value;
    }

    /** Preserve ambient PCRE state by declining prior errors and unsupported limits. */
    public static function parserReady(): bool
    {
        static $native = null;
        if ($native === null) {
            $native = true;
            foreach (['preg_last_error', 'ini_get'] as $name) {
                if (! \function_exists($name) || ! (new \ReflectionFunction($name))->isInternal()) {
                    $native = false;
                    break;
                }
            }
        }

        return $native && \preg_last_error() === \PREG_NO_ERROR
            && \ini_get('pcre.backtrack_limit') === '1000000'
            && \ini_get('pcre.recursion_limit') === '100000'
            && \ini_get('pcre.jit') === '1';
    }

    /** Instance state stays live; crafted public properties and invalid C state remain native. */
    public static function timestamp(\DateTimeInterface $date): ?int
    {
        if (\get_object_vars($date) !== []) {
            return null;
        }
        try {
            return $date->getTimestamp();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function immutableUtc(array $definitions): bool
    {
        foreach (['is_string', 'is_numeric', 'preg_replace', 'spl_object_id', 'strlen', 'substr'] as $name) {
            if (! \function_exists($name) || ! (new \ReflectionFunction($name))->isInternal()) {
                return false;
            }
        }
        foreach (['Carbon\CarbonImmutable', 'Carbon\CarbonTimeZone', 'Carbon\FactoryImmutable'] as $name) {
            if (! \class_exists($name, false) || ! DefinitionPlan::accepts($name, $definitions)) {
                return false;
            }
        }

        return true;
    }
}
