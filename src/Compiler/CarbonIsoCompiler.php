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
                        'php' => 'Y-m-d\\TH:i:s.u'.($zone === 'Z' ? 'P' : '\\Z'),
                        'expanded' => $year === 'YYYYYY',
                        'offset' => $zone === 'Z',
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
if ($__elideCarbonWarmed && $__elideCarbonEligible && \PHP_INT_SIZE === 8 && (! $__elideCarbonPlans[$format]['offset'] || \ini_get('precision') === '14') && \Elide\Runtime\CarbonIsoPolicy::timestamp($this) !== null) {
    $result = $this->rawFormat($__elideCarbonPlans[$format]['php']);
    if ($result[0] !== '-' || \strpos($result, (string) \PHP_INT_MIN.'-') !== 0) {
    if (! $__elideCarbonPlans[$format]['expanded']) { return $result; }
    $__elideYearEnd = \strpos($result, '-', 1);
    if ($__elideYearEnd !== false) {
        $__elideYear = \substr($result, 0, $__elideYearEnd);
        $__elideNegative = $__elideYear[0] === '-';
        $__elideDigits = $__elideNegative ? \substr($__elideYear, 1) : $__elideYear;
        return ($__elideNegative ? '-' : '+').\str_pad($__elideDigits, 6, '0', \STR_PAD_LEFT).\substr($result, $__elideYearEnd);
    }
    }
}
CODE;
            $prefix = str_replace(['PLANS', 'DEFINITIONS', 'FILES', 'CLASSES'], [var_export($plans, true), var_export($definitions, true), var_export($files, true), var_export($classes, true)], $prefix);
            $overlay = FrameworkTraitSource::render($trait, $root, 'isoFormat', $prefix, 'if ($__elideCarbonEligible) { $__elideCarbonWarmed = true; } ');
            $path = 'framework/CarbonDate.php';
            $this->diagnostics[] = new Diagnostic('carbon-numeric-iso', 'compiled', 'Carbon\\Traits\\Date::isoFormat', 'Four guarded numeric C-format plans; native cold binding, current date state and expanded-year semantics retained.');

            $result = ['files' => [$path => $overlay['source']], 'map' => [$trait->getName() => ['file' => $path, 'original' => $overlay['original'], 'allow_loaded' => true]]];
            try {
                $this->immutableUtc($root, $definitions, $result);
            } catch (LogicException|\ReflectionException $unsupported) {
                $this->diagnostics[] = new Diagnostic('carbon-numeric-iso', 'fallback', 'Carbon\Traits\Creator::instance', $unsupported->getMessage());
            }

            return $result;
        } catch (LogicException|\ReflectionException $error) {
            $this->diagnostics[] = new Diagnostic('carbon-numeric-iso', 'fallback', 'Carbon\\Traits\\Date::isoFormat', $error->getMessage());

            return $empty;
        }
    }

    /**
     * Carbon's instance() constructs the immutable value first, then applies settings.
     * With only a UTC timezone, the assigned options are already null. shiftTimezone()
     * would format, rezone and reparse an immutable clone whose result is discarded.
     * Retain the original creation, timezone lookup, settings read and cold call.
     */
    private function immutableUtc(string $root, array $definitions, array &$result): void
    {
        foreach ([
            'Carbon\Factory' => '02605792b78eeb572ba9644b57ec21e5bd498770a0c7aaa6554d338765548108',
            'Carbon\FactoryImmutable' => 'ef2a1419d2c3fa66ab71ad79ce5c069e54a060acda0d0a79895851c322efb474',
            'Carbon\CarbonTimeZone' => 'a866484710506e758fbd31f9a2096b55325391fc7537ea189bd509dd4750f2fc',
            'Carbon\Traits\Creator' => '82eed456f63d2eee5dcf0990111daa50068f62713fa12e630b0dafa9ec13c4e5',
            'Carbon\Traits\ObjectInitialisation' => '95700b7eee8011c0ae0a461b5c34c2fee5271df938fdfa670baaac79cab8f2ea',
            'Carbon\Traits\Options' => '05619d097672b095c39c163e2fa514326056301675005445534c8d2d89fd5603',
            'Carbon\Traits\Modifiers' => '3fa3b46a794e51ec6c6a84090c21a84103986d34c130a36cf56d96181bff839f',
            'Carbon\Traits\StaticOptions' => '0ef3d75f6f5a57a48e333a12b1e9ab47d204e78e97c7b80f156a2e6c93564501',
            'Carbon\Traits\LocalFactory' => 'dd91dfab65d71167276cb3430fb3887c496b14d145e537b7561565a038be1bdd',
        ] as $name => $hash) {
            $dependency = new ReflectionClass($name);
            $file = $dependency->getFileName();
            if ($dependency->getName() !== $name || ! $file || ! is_file($file) || hash_file('sha256', $file) !== $hash) {
                throw new LogicException('Unrecognized Carbon immutable conversion dependency.');
            }
            $definitions += Definition::of($dependency, $root);
            Metadata::useClass($dependency);
        }
        $creator = new ReflectionClass('Carbon\Traits\Creator');
        $overlay = FrameworkTraitSource::render($creator, $root, 'instance', '', '', null);
        $guard = <<<'GUARD'
static $__elideUtcReady = null, $__elideUtcPrimed = false;
if (static::class === \Carbon\CarbonImmutable::class
    && ($date::class === \Illuminate\Support\Carbon::class || $date::class === \Carbon\Carbon::class)
    && $settings === ['timezone' => 'UTC']
    && ($__elideUtcReady ??= \Elide\Runtime\CarbonIsoPolicy::immutableUtc(DEFINITIONS))
    && \Elide\Runtime\CarbonIsoPolicy::parserReady()
    && !\function_exists('Carbon\\preg_replace') && !\function_exists('Carbon\\is_numeric')
    && !\function_exists('Carbon\\Traits\\spl_object_id')
    && \DateTimeImmutable::getLastErrors() === false
    && $instance->getClock() === null && \Carbon\FactoryImmutable::getCurrentClock() === null
    && \Carbon\FactoryImmutable::getDefaultInstance()::class === \Carbon\FactoryImmutable::class
    && !isset(\Carbon\FactoryImmutable::getDefaultInstance()->getSettings()['formatFunction'])
    && static::$formatFunction === null
    && \strlen($__elideYearZone = $instance->rawFormat('Y e')) === 8
    && $__elideYearZone[0] !== '0' && \substr($__elideYearZone, 4) === ' UTC') {
    if ($__elideUtcPrimed) { return $instance; }
    $instance->settings($settings);
    $__elideUtcPrimed = true;
} else {
    $instance->settings($settings);
}
GUARD;
        $guard = MethodBodySource::singleLine(str_replace('DEFINITIONS', var_export($definitions, true), $guard));
        $overlay['source'] = str_replace('$instance->settings($settings);', $guard, $overlay['source'], $count);
        if ($count !== 1) {
            throw new LogicException('Ambiguous Carbon settings application.');
        }
        $this->diagnostics[] = new Diagnostic('carbon-numeric-iso', 'compiled', 'Carbon\Traits\Creator::instance', 'Guard the discarded immutable timezone shift after stock UTC conversion.');
        $path = 'framework/CarbonCreator.php';
        $result['files'][$path] = $overlay['source'];
        $result['map'][$creator->getName()] = ['file' => $path, 'original' => $overlay['original'], 'allow_loaded' => true];
    }
}
