<?php

declare(strict_types=1);

namespace Elide\Runtime;

use Elide\Support\Filesystem;
use RuntimeException;

/** Owned framework class maps; original vendor files are never changed. */
final class FrameworkOverlay
{
    public static function install(array $map, string $directory): void
    {
        $active = [];
        foreach ($map as $class => $entry) {
            if (class_exists($class, false) || interface_exists($class, false) || trait_exists($class, false)) {
                if ($entry['allow_loaded'] ?? false) {
                    continue;
                }
                throw new RuntimeException('Framework overlays must activate before their target classes are loaded.');
            }
            $original = self::source($entry['original']);
            $generated = Filesystem::within($directory, $entry['file']);
            DefinitionPlan::framework($original, $generated);
            $active[$class] = $entry;
        }
        spl_autoload_register(static function (string $class) use ($active, $directory): void {
            if (isset($active[$class])) {
                $entry = $active[$class];
                // Recheck at declaration, since helpers may be loaded after activation.
                if (isset($entry['builtins']) && ! self::stockBuiltins($class, $entry['builtins'])) {
                    $source = self::source($entry['original']);
                    DefinitionPlan::framework($source, $source);
                    require_once $source;

                    return;
                }
                require $directory.'/'.$entry['file'];
            }
        }, true, true);
    }

    /** @param list<string> $names */
    public static function stockBuiltins(string $class, array $names): bool
    {
        $scope = \substr($class, 0, \strrpos($class, '\\') + 1);
        foreach ($names as $name) {
            if (\function_exists($scope.$name) || ! \function_exists($name) || ! (new \ReflectionFunction($name))->isInternal()) {
                return false;
            }
        }

        return true;
    }

    /** Called inside a generated pure-declaration file, immediately before its conditional class. */
    public static function prepare(string $class, array $original, array $traits, array $expected, array $interfaces = []): bool
    {
        // PHP 8.5 tracing JIT can crash on a hooked Application property when
        // its Container parent was too new for OPcache. Use the original parent
        // in that mixed state, before declaring any generated class.
        if ($class === 'Illuminate\Container\Container' && self::uncachedJitParent($original)) {
            $source = self::source($original);
            DefinitionPlan::framework($source, $source);
            require_once $source;

            return false;
        }
        foreach ($traits as $trait) {
            if (! trait_exists($trait) || ! DefinitionPlan::accepts($trait, $expected)) {
                $source = self::source($original);
                DefinitionPlan::framework($source, $source);
                require_once $source;

                return false;
            }
        }
        // PHP binds direct traits in source order before direct interfaces for parentless classes.
        foreach ($interfaces as $interface) {
            if (! interface_exists($interface) || ! DefinitionPlan::accepts($interface, $expected)) {
                $source = self::source($original);
                DefinitionPlan::framework($source, $source);
                require_once $source;

                return false;
            }
        }
        if (class_exists($class, false) || interface_exists($class, false) || trait_exists($class, false)) {
            throw new RuntimeException('Framework target was declared during dependency loading.');
        }

        return true;
    }

    private static function uncachedJitParent(array $original): bool
    {
        if (\in_array(\strtolower((string) \ini_get('opcache.jit')), ['', '0', 'off', 'disable'], true)) {
            return false;
        }

        // Restricted OPcache APIs emit warnings even for status queries.
        if (\ini_get('opcache.restrict_api') !== '' || ! \function_exists('opcache_is_script_cached') || ! \function_exists('opcache_get_status')) {
            return true;
        }

        return ! \opcache_is_script_cached(DefinitionPlan::frameworkFile(self::source($original)))
            && (\opcache_get_status(false)['jit']['on'] ?? false);
    }

    private static function source(array $source): string
    {
        return isset($source['project']) ? constant('Elide\\Generated\\PROJECT_ROOT').'/'.$source['project'] : $source['external'];
    }
}
