<?php
class Proof {
private function __elide_builtinSuccess()
{
    if (\get_class($this) !== self::class || isset($this->messages) || $this->extensions !== [] || $this->excludeAttributes !== [] || $this->ensureExponentWithinAllowedRangeUsing !== null || $this->rules === [] || $this->defaultNumericRules !== ['Numeric', 'Integer', 'Decimal'] || $this->numericRules !== $this->defaultNumericRules || $this->dependentRules !== array(0 => 'After', 1 => 'AfterOrEqual', 2 => 'Before', 3 => 'BeforeOrEqual', 4 => 'Confirmed', 5 => 'Different', 6 => 'ExcludeIf', 7 => 'ExcludeUnless', 8 => 'ExcludeWith', 9 => 'ExcludeWithout', 10 => 'Gt', 11 => 'Gte', 12 => 'Lt', 13 => 'Lte', 14 => 'AcceptedIf', 15 => 'DeclinedIf', 16 => 'RequiredIf', 17 => 'RequiredIfAccepted', 18 => 'RequiredIfDeclined', 19 => 'RequiredUnless', 20 => 'RequiredWith', 21 => 'RequiredWithAll', 22 => 'RequiredWithout', 23 => 'RequiredWithoutAll', 24 => 'PresentIf', 25 => 'PresentUnless', 26 => 'PresentWith', 27 => 'PresentWithAll', 28 => 'Prohibited', 29 => 'ProhibitedIf', 30 => 'ProhibitedIfAccepted', 31 => 'ProhibitedIfDeclined', 32 => 'ProhibitedUnless', 33 => 'Prohibits', 34 => 'MissingIf', 35 => 'MissingUnless', 36 => 'MissingWith', 37 => 'MissingWithAll', 38 => 'Same', 39 => 'Unique')) {
        return false;
    }
    static $__elide_sdk;
    if (!(\class_exists('Illuminate\Support\MessageBag', false) && \class_exists('Illuminate\Support\Str', false) && \class_exists('Illuminate\Support\Arr', false) && \class_exists('Illuminate\Validation\ValidationRuleParser', false)) || !$__elide_sdk ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\MessageBag', array('Countable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\Jsonable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Jsonable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\MessageBag' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/MessageBag.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Countable', 1 => 'Illuminate\Contracts\Support\Arrayable'), 'instantiable' => false), 'Illuminate\Contracts\Support\MessageProvider' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/MessageProvider.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\MessageBag' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/MessageBag.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Countable', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Support\Jsonable', 3 => 'Illuminate\Contracts\Support\MessageBag', 4 => 'Illuminate\Contracts\Support\MessageProvider', 5 => 'JsonSerializable', 6 => 'Stringable'), 'instantiable' => true), 'JsonSerializable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Str', array('Illuminate\Support\Str' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Str.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Arr', array('Illuminate\Support\Arr' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Validation\ValidationRuleParser', array('Illuminate\Validation\ValidationRuleParser' => array('external' => '/home/runner/work/_temp/elide-confirmation-49049640600-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidationRuleParser.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
        return false;
    }
    // Keep checks live; PHP function names are case-insensitive and folded at compile time.
    foreach (array(0 => 'illuminate\validation\concerns\is_numeric', 1 => 'illuminate\validation\concerns\is_array', 2 => 'illuminate\validation\concerns\count', 3 => 'illuminate\validation\concerns\mb_strlen', 4 => 'illuminate\validation\concerns\is_null', 5 => 'illuminate\validation\concerns\is_string', 6 => 'illuminate\validation\concerns\trim', 7 => 'illuminate\validation\concerns\is_countable', 8 => 'illuminate\validation\concerns\filter_var', 9 => 'illuminate\validation\concerns\is_int', 10 => 'illuminate\validation\concerns\strpbrk', 11 => 'illuminate\support\is_array', 12 => 'illuminate\support\is_null', 13 => 'illuminate\support\is_float', 14 => 'illuminate\support\is_int', 15 => 'illuminate\support\array_key_exists', 16 => 'illuminate\support\str_contains', 17 => 'illuminate\support\explode', 18 => 'illuminate\support\value', 19 => 'illuminate\support\preg_split', 20 => 'illuminate\support\mb_split', 21 => 'illuminate\support\array_map', 22 => 'illuminate\support\implode', 23 => 'illuminate\support\mb_ucfirst', 24 => 'illuminate\support\mb_strtoupper', 25 => 'illuminate\support\mb_substr', 26 => 'illuminate\support\str_replace', 27 => 'illuminate\support\mb_strtolower', 28 => 'illuminate\support\is_iterable', 29 => 'illuminate\support\array_reverse', 30 => 'illuminate\validation\is_array', 31 => 'illuminate\validation\str_contains', 32 => 'illuminate\validation\explode', 33 => 'illuminate\validation\trim', 34 => 'illuminate\validation\str_getcsv', 35 => 'illuminate\validation\in_array', 36 => 'illuminate\validation\strtolower') as $helper) {
        if (\function_exists($helper)) {
            return false;
        }
    }
    // Read live derived cache state, never retain its contents between calls.
    // A Str subclass can expose a setter for this inherited protected property.
    static $readStudlyCache;
    $readStudlyCache ??= \Closure::bind(static function () {
        return \Illuminate\Support\Str::$studlyCache;
    }, null, \Illuminate\Support\Str::class);
    $studlyCache = $readStudlyCache();
    if (!\is_array($studlyCache)) {
        return false;
    }
    foreach (['required' => 'Required', 'string' => 'String', 'array' => 'Array', 'integer' => 'Integer', 'min' => 'Min', 'max' => 'Max'] as $key => $expected) {
        if (isset($studlyCache[$key]) && $studlyCache[$key] !== $expected) {
            return false;
        }
    }
    if (!\is_array($this->data)) {
        return false;
    }
    foreach ($this->rules as $attribute => $rules) {
        if (!\in_array('required', $rules, true)) {
            return false;
        }
        // Match Arr::get's exact-key precedence, then its segment traversal.
        // Never read an ArrayAccess object or invoke an application accessor.
        if (\array_key_exists($attribute, $this->data)) {
            $value = $this->data[$attribute];
        } else {
            $value = $this->data;
            foreach (\explode('.', (string) $attribute) as $segment) {
                if (!\is_array($value) || !\array_key_exists($segment, $value)) {
                    return false;
                }
                $value = $value[$segment];
            }
        }
        if (\is_object($value) || \is_resource($value)) {
            return false;
        }
        // PHP 8.5 reports nonfinite float coercions. Do not speculate and then
        // repeat an observable native warning when falling back.
        if (\is_float($value) && !\is_finite($value)) {
            return false;
        }
        $integer = \in_array('integer', $rules, true);
        $size = null;
        foreach ($rules as $rule) {
            if (!\is_string($rule)) {
                return false;
            }
            switch ($rule) {
                case 'required':
                    $valid = $this->validateRequired($attribute, $value);
                    break;
                case 'string':
                    $valid = $this->validateString($attribute, $value);
                    break;
                case 'array':
                    $valid = $this->validateArray($attribute, $value);
                    break;
                case 'integer':
                    $valid = $this->validateInteger($attribute, $value);
                    break;
                default:
                    if (!\is_string($rule) || !\preg_match('/^(min|max):([0-9]{1,9})$/D', $rule, $parts)) {
                        return false;
                    }
                    // Native size rules may stringify values. Objects/files never enter here.
                    if (!\is_scalar($value) && !\is_array($value) && $value !== null) {
                        return false;
                    }
                    // Bounded integer operands are exactly representable; no decimal or
                    // scientific-notation normalization, callbacks or rounding is skipped.
                    if ($size === null) {
                        if (\is_array($value)) {
                            $size = \count($value);
                        } elseif (!$integer && \is_string($value)) {
                            $size = \mb_strlen($value);
                        } elseif ($integer && \is_int($value)) {
                            $size = $value;
                        }
                    }
                    if ($size !== null) {
                        $valid = $parts[1] === 'min' ? $size >= (int) $parts[2] : $size <= (int) $parts[2];
                    } else {
                        $valid = $parts[1] === 'min' ? $this->validateMin($attribute, $value, [$parts[2]]) : $this->validateMax($attribute, $value, [$parts[2]]);
                    }
            }
            if (!$valid) {
                return false;
            }
            $lastRule = $rule;
        }
    }
    $this->messages = new MessageBag();
    [$this->distinctValues, $this->distinctValueGroups, $this->failedRules] = [[], [], []];
    $this->currentRule = $lastRule;
    return true;
}
}
