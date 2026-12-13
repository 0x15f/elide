<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Diagnostic;
use Elide\Runtime\CarbonIsoPolicy;
use Elide\Source\Definition;
use Elide\Source\Metadata;
use LogicException;
use ReflectionClass;

final class CarbonIsoCompiler
{
    public array $diagnostics = [];

    /** Exact independently reviewed public protocols, not package version acceptance. */
    private const PROTOCOLS = [
        '2271636f27b87687a99c944fa4dc067c8541236ec3350a0b6df8fa9f89d4fa91',
        'c5ae0098ab49fc61237bfdb331f41d07d269aa76b8c83ae4cb42a5e8d7741581',
    ];

    private const UNIT = '2cf1738d70d88bfcc4f6724e7e2e4d8407205fcfee7d5565666bd0ba5ed3e595';

    private const CLASSES = ['Carbon\\Carbon' => '04c14b487d33a16b4b10b54504e8261938747e0e3b1942f4b23ff4d4bb378d36',
        'Carbon\\CarbonImmutable' => '0e3fff84071c3ee0f245ff82787fa81fb62c33679a1b2e74093475ed6a55f4d9'];

    private const LARAVEL = ['349b50ba1ae2a00dc919a9fea2d7d1899f788c4800cfaaf2dc63c8ce3bb88eeb', 'a44878edff37bd10149b73b4572b70d70f3565b9fe999908dfdf052cc10e7278'];

    private const CONSTANTS = ['Carbon\\Constants\\UnitValue' => 'f1f6ae92f37618ce154ecec50b1a1fc9400144d4bf45c5f5de529a6a0424f511',
        'Carbon\\Constants\\Format' => '1fd12c2fe784ec59af0dd6c29573c12855982216ff417b372cdeb0b73055bfe4'];

    private const CONVERTER = '75c6b15488149f3a0c579452b6193a11bd11e3b0cc7d46d9c388262d40211cdf';

    public function compile(string $root): array
    {
        $empty = ['files' => [], 'map' => []];
        try {
            $trait = new ReflectionClass('Carbon\\Traits\\Date');
            $converter = new ReflectionClass('Carbon\\Traits\\Converter');
            if (! is_string($trait->getFileName()) || ! is_file($trait->getFileName())
                || ! is_string($converter->getFileName()) || ! is_file($converter->getFileName())
                || ! in_array(hash_file('sha256', $trait->getFileName()), self::PROTOCOLS, true)
                || hash_file('sha256', $converter->getFileName()) !== self::CONVERTER) {
                throw new LogicException('Installed Carbon numeric ISO source protocol is unsupported.');
            }
            if (! NativeMethod::matches(NativeMethod::read('Carbon\\Unit', 'toName'), 'public static function toName(self|string $unit): string { return $unit instanceof self ? $unit->value : $unit; }')) {
                throw new LogicException('Installed Carbon Unit name protocol is unsupported.');
            }
            foreach (self::CONSTANTS as $name => $hash) {
                $constantOwner = new ReflectionClass($name);
                if (! $constantOwner->isInterface() || ! is_string($constantOwner->getFileName()) || ! is_file($constantOwner->getFileName()) || hash_file('sha256', $constantOwner->getFileName()) !== $hash) {
                    throw new LogicException('Installed Carbon constant interface source protocol is unsupported.');
                }
                Metadata::useClass($constantOwner);
            }
            $pattern = (new ReflectionClass('Carbon\\CarbonInterface'))->getReflectionConstant('ISO_FORMAT_REGEXP');
            if ($pattern === false || $pattern->getDeclaringClass()->getName() !== 'Carbon\\Constants\\Format' || $pattern->getValue() !== '(O[YMDHhms]|[Hh]mm(ss)?|Mo|MM?M?M?|Do|DDDo|DD?D?D?|ddd?d?|do?|w[o|w]?|W[o|W]?|Qo?|YYYYYY|YYYYY|YYYY|YY?|N{1,5}|yo|y{1,4}|g{1,5}|G{1,5}|e|E|a|A|hh?|HH?|kk?|mm?|ss?|S{1,9}|x|X|zz?|ZZ?)') {
                throw new LogicException('Installed Carbon numeric token pattern is unsupported.');
            }
            $unit = new ReflectionClass('Carbon\\Unit');
            if (! $unit->isEnum() || ! is_string($unit->getFileName()) || ! is_file($unit->getFileName()) || hash_file('sha256', $unit->getFileName()) !== self::UNIT) {
                throw new LogicException('Installed Carbon Unit source protocol is unsupported.');
            }
            Metadata::useClass($unit);
            $definitions = Definition::of($unit, $root);
            $files = ['date' => $trait->getFileName(), 'converter' => $converter->getFileName()];
            $classes = [];
            foreach ([...self::CLASSES, 'Illuminate\\Support\\Carbon' => self::LARAVEL] as $name => $hash) {
                $optional = $name === 'Illuminate\\Support\\Carbon';
                try {
                    $class = new ReflectionClass($name);
                    $hashes = is_array($hash) ? $hash : [$hash];
                    if (! is_string($class->getFileName()) || ! is_file($class->getFileName()) || ! in_array(hash_file('sha256', $class->getFileName()), $hashes, true)) {
                        throw new LogicException('Installed Carbon class source protocol is unsupported.');
                    }
                    $base = CarbonIsoPolicy::CLASS_BASES[$name];
                    $parent = $base === 'Carbon\\Carbon' ? 'DateTime' : 'DateTimeImmutable';
                    foreach (CarbonIsoPolicy::NUMERIC_METHODS as $methodName => $source) {
                        $method = $class->getMethod($methodName);
                        if ($method->getDeclaringClass()->getName() !== $base || $method->getFileName() !== $files[$source]) {
                            throw new LogicException('Carbon numeric method ownership is unsupported.');
                        }
                    }
                    foreach (['getTimestamp', 'getOffset'] as $methodName) {
                        $method = $class->getMethod($methodName);
                        if (! $method->isInternal() || $method->getDeclaringClass()->getName() !== $parent) {
                            throw new LogicException('Carbon native date state accessor is unsupported.');
                        }
                    }
                    foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
                        if (! $property->isStatic()) {
                            throw new LogicException('Carbon public property declarations require native formatting.');
                        }
                    }
                    foreach (['year', 'second', 'micro'] as $property) {
                        if ($class->hasProperty($property)) {
                            throw new LogicException('Carbon numeric property shadows require native formatting.');
                        }
                    }
                    foreach (['SECONDS_PER_MINUTE', 'MINUTES_PER_HOUR'] as $constantName) {
                        $constant = $class->getReflectionConstant($constantName);
                        if ($constant === false || $constant->getDeclaringClass()->getName() !== 'Carbon\\Constants\\UnitValue' || $constant->getValue() !== 60) {
                            throw new LogicException('Carbon numeric unit constant overrides require native formatting.');
                        }
                    }
                    $candidateDefinitions = Definition::of($class, $root);
                    Metadata::useClass($class);
                    $definitions += $candidateDefinitions;
                    $classes[$name] = true;
                } catch (LogicException|\ReflectionException $error) {
                    if (! $optional) {
                        throw $error;
                    }
                    $this->diagnostics[] = new Diagnostic('carbon-numeric-iso', 'fallback', $name, $error->getMessage());
                }
            }
            $plans = [];
            foreach (['YYYY', 'YYYYYY'] as $year) {
                foreach (['[Z]', 'Z'] as $zone) {
                    $plans[$year.'-MM-DD[T]HH:mm:ss.SSSSSS'.$zone] = [
                        ['t', $year], ['l', '-'], ['t', 'MM'], ['l', '-'], ['t', 'DD'], ['l', 'T'],
                        ['t', 'HH'], ['l', ':'], ['t', 'mm'], ['l', ':'], ['t', 'ss'], ['l', '.'],
                        ['t', 'SSSSSS'], [$zone === 'Z' ? 't' : 'l', 'Z'],
                    ];
                }
            }
            $prefix = <<<'CODE'
static $__elideCarbonWarmed = false; static $__elideCarbonPolicies = []; static $__elideCarbonPlans = PLANS; static $__elideCarbonClasses = CLASSES;
$__elideCarbonEligible = isset($__elideCarbonPlans[$format])
    && isset($__elideCarbonClasses[$this::class])
    && \Elide\Runtime\CarbonIsoPolicy::parserReady()
    && \class_exists('Carbon\\Unit', false)
    && ($__elideCarbonPolicies[$this::class] ??= \Elide\Runtime\CarbonIsoPolicy::accepts($this::class, DEFINITIONS, FILES))
    && \mb_internal_encoding() === 'UTF-8'
    && ! \function_exists('Carbon\\Traits\\mb_strlen') && ! \function_exists('Carbon\\Traits\\mb_substr')
    && ! \function_exists('Carbon\\Traits\\preg_match') && ! \function_exists('Carbon\\Traits\\array_key_last')
    && ! \function_exists('Carbon\\Traits\\array_pop')
    && ! \function_exists('Carbon\\Traits\\str_pad') && ! \function_exists('Carbon\\Traits\\abs')
    && ! \function_exists('Carbon\\Traits\\is_numeric') && ! \function_exists('Carbon\\Traits\\floor')
    && ! \defined('Carbon\\Traits\\STR_PAD_LEFT');
if ($__elideCarbonWarmed && $__elideCarbonEligible && \Elide\Runtime\CarbonIsoPolicy::timestamp($this) !== null) {
    $originalFormat ??= $format; $units = static::getIsoUnits(); $result = '';
    foreach ($__elideCarbonPlans[$format] as [$kind, $code]) {
        if ($kind === 'l') { $result .= $code; continue; }
        $sequence = $units[$code] ?? '';
        if ($sequence instanceof Closure) { $sequence = $sequence($this, $originalFormat); }
        elseif (\is_array($sequence)) { try { $sequence = $this->{$sequence[0]}(...$sequence[1]); }
            catch (ReflectionException | InvalidArgumentException | BadMethodCallException) { $sequence = ''; } }
        elseif (\is_string($sequence)) { $sequence = $this->$sequence ?? $code; }
        $result .= $sequence;
    }
    return $result;
}
CODE;
            $prefix = str_replace(['PLANS', 'DEFINITIONS', 'FILES', 'CLASSES'], [var_export($plans, true), var_export($definitions, true), var_export($files, true), var_export($classes, true)], $prefix);
            $overlay = FrameworkTraitSource::render($trait, $root, 'isoFormat', $prefix, 'if ($__elideCarbonEligible) { $__elideCarbonWarmed = true; } ');
            $path = 'framework/CarbonDate.php';
            $this->diagnostics[] = new Diagnostic('carbon-numeric-iso', 'compiled', 'Carbon\\Traits\\Date::isoFormat', 'Four immutable numeric plans; cold parser/helper binding and all live token operations retained.');

            return ['files' => [$path => $overlay['source']], 'map' => [$trait->getName() => ['file' => $path, 'original' => $overlay['original'], 'allow_loaded' => true]]];
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('carbon-numeric-iso', 'fallback', 'Carbon\\Traits\\Date::isoFormat', $error->getMessage());

            return $empty;
        }
    }
}
