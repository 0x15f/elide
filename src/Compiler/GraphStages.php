<?php

declare(strict_types=1);

namespace Elide\Compiler;

use LogicException;

/** Lower only inert warm SDK branches; retain native frames around extension points. */
final class GraphStages
{
    private const CONCRETE = 'protected function getConcrete($abstract) { if (isset($this->bindings[$abstract])) { return $this->bindings[$abstract][\'concrete\']; } if (($this->checkedForAttributeBindings[$abstract] ?? false) || ! is_string($abstract)) { return $abstract; } return $this->getConcreteBindingFromAttributes($abstract); }';

    public static function supported(): bool
    {
        $recipes = [
            'getConcrete' => self::CONCRETE,
            'getExtenders' => 'protected function getExtenders($abstract) { return $this->extenders[$this->getAlias($abstract)] ?? []; }',
            'isShared' => 'public function isShared($abstract) { if (isset($this->instances[$abstract])) { return true; } if (isset($this->bindings[$abstract][\'shared\']) && $this->bindings[$abstract][\'shared\'] === true) { return true; } if (! class_exists($abstract)) { return false; } if (($scopedType = $this->getScopedTyped($abstract)) === null) { return false; } if ($scopedType === \'scoped\') { if (! in_array($abstract, $this->scopedInstances, true)) { $this->scopedInstances[] = $abstract; } } return true; }',
        ];
        try {
            foreach (['getConcreteBindingFromAttributes', 'getScopedTyped'] as $helper) {
                $method = new \ReflectionMethod('Illuminate\\Container\\Container', $helper);
                if ($method->isPrivate() || $method->isStatic()) {
                    return false;
                }
            }
            foreach ($recipes as $method => $recipe) {
                if (! NativeMethod::matches(NativeMethod::read('Illuminate\\Container\\Container', $method), $recipe, $method === 'getConcrete' ? self::legacyRecipe() : $recipe)) {
                    return false;
                }
            }
        } catch (LogicException|\ReflectionException) {
            return false;
        }

        return true;
    }

    private static function legacyRecipe(): string
    {
        return str_replace('if (($this->checkedForAttributeBindings', 'if ($this->environmentResolver === null || ($this->checkedForAttributeBindings', self::CONCRETE);
    }

    public static function legacyConcrete(): bool
    {
        return NativeMethod::matches(NativeMethod::read('Illuminate\\Container\\Container', 'getConcrete'), self::legacyRecipe());
    }

    public static function lower(string $source, string $key, bool $legacyConcrete = false): string
    {
        $binding = '$this->bindings['.$key.']';
        $plainBindings = 'isset($this->bindings) && \\is_array($this->bindings)';
        // A malformed/opaque binding, cold attributes or missing storage must execute the
        // complete native getter. Its frame is visible to virtual attribute helpers.
        $bound = $plainBindings.' && isset('.$binding.') && \\is_array('.$binding.') && \\array_key_exists(\'concrete\', '.$binding.')';
        $warm = $plainBindings.' && ! isset('.$binding.') && isset($this->checkedForAttributeBindings) && \\is_array($this->checkedForAttributeBindings)'
            .($legacyConcrete ? ' && isset($this->environmentResolver)' : '')
            .' && ($this->checkedForAttributeBindings['.$key.'] ?? false)';
        $source = str_replace('$concrete = $this->getConcrete('.$key.');',
            'if ('.$bound.') { $concrete = '.$binding.'[\'concrete\']; } elseif ('.$warm.') { $concrete = '.$key.'; } else { $concrete = $this->getConcrete('.$key.'); }', $source);
        // No alias path is skipped: an alias added by a constructor takes the native
        // getter, including the getExtenders frame around getAlias and its failures.
        $plainExtenders = 'isset($this->aliases, $this->extenders) && \\is_array($this->aliases) && \\is_array($this->extenders) && ! isset($this->aliases['.$key.'])';
        $source = str_replace('$this->getExtenders('.$key.')',
            '(('.$plainExtenders.') ? ($this->extenders['.$key.'] ?? []) : $this->getExtenders('.$key.'))', $source);
        // Native isShared owns all class-loading, attribute/scoping and malformed
        // storage paths. A virtual getScopedTyped must still see that native frame.
        $shared = 'isset($this->instances) && \\is_array($this->instances) && (isset($this->instances['.$key.']) || ('.$plainBindings.' && isset('.$binding.') && \\is_array('.$binding.') && isset('.$binding.'[\'shared\']) && '.$binding.'[\'shared\'] === true))';

        return str_replace('if ($this->isShared('.$key.'))',
            'if (('.$shared.') || $this->isShared('.$key.'))', $source);
    }
}
