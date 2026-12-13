<?php

declare(strict_types=1);

namespace Elide\Runtime;

use RuntimeException;

/** Narrow pure-trait loading guard; never substitutes inherited class declarations. */
final class FrameworkTraitOverlay
{
    public static function prepare(string $name, array $original, array $traits, array $expected): bool
    {
        foreach ($traits as $trait) {
            if (! trait_exists($trait) || ! DefinitionPlan::accepts($trait, $expected)) {
                $source = isset($original['project']) ? constant('Elide\\Generated\\PROJECT_ROOT').'/'.$original['project'] : $original['external'];
                DefinitionPlan::framework($source, $source);
                require_once $source;

                return false;
            }
        }
        if (class_exists($name, false) || interface_exists($name, false) || trait_exists($name, false)) {
            throw new RuntimeException('Framework trait target was declared during dependency loading.');
        }

        return true;
    }
}
