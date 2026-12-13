<?php

namespace Illuminate\Validation;

use Closure;
use Illuminate\Contracts\Validation\CompilableRules;
use Illuminate\Contracts\Validation\InvokableRule;
use Illuminate\Contracts\Validation\ParameterizedRule;
use Illuminate\Contracts\Validation\Rule as RuleContract;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\ArrayRule;
use Illuminate\Validation\Rules\Date;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Numeric;
use Illuminate\Validation\Rules\StringRule;
use Illuminate\Validation\Rules\Unique;
if (\Elide\Runtime\FrameworkOverlay::prepare('Illuminate\Validation\ValidationRuleParser', array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidationRuleParser.php'), array(), array('Illuminate\Validation\ValidationRuleParser' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidationRuleParser.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)), array())) {
    class ValidationRuleParser
    {
        /**
         * The data being validated.
         *
         * @var array
         */
        public $data;
        /**
         * The implicit attributes.
         *
         * @var array
         */
        public $implicitAttributes = [];
        /**
         * Create a new validation rule parser.
         */
        public function __construct(array $data)
        {
            $this->data = $data;
        }
        /**
         * Parse the human-friendly rules into a full rules array for the validator.
         *
         * @param  array  $rules
         * @return \stdClass
         */
        public function explode($rules)
        {
            $this->implicitAttributes = [];
            $rules = $this->explodeRules($rules);
            return (object) ['rules' => $rules, 'implicitAttributes' => $this->implicitAttributes];
        }
        /**
         * Explode the rules into an array of explicit rules.
         *
         * @param  array  $rules
         * @return array
         */
        protected function explodeRules($rules)
        {
            foreach ($rules as $key => $rule) {
                if (\str_contains($key, '*')) {
                    $rules = $this->explodeWildcardRules($rules, $key, [$rule]);
                    unset($rules[$key]);
                } else {
                    $rules[$key] = $this->explodeExplicitRule($rule, $key);
                }
            }
            return $rules;
        }
        /**
         * Explode the explicit rule into an array if necessary.
         *
         * @param  mixed  $rule
         * @param  string  $attribute
         * @return array
         */
        protected function explodeExplicitRule($rule, $attribute)
        {
            if (\is_string($rule)) {
                return \explode('|', $rule);
            }
            if (\is_object($rule)) {
                if ($rule instanceof \Illuminate\Validation\Rules\ArrayRule || $rule instanceof \Illuminate\Validation\Rules\Date || $rule instanceof \Illuminate\Validation\Rules\Numeric || $rule instanceof \Illuminate\Validation\Rules\StringRule) {
                    return \explode('|', (string) $rule);
                }
                return \Illuminate\Support\Arr::wrap($this->prepareRule($rule, $attribute));
            }
            $rules = [];
            foreach ($rule as $value) {
                if ($value instanceof \Illuminate\Validation\Rules\ArrayRule || $value instanceof \Illuminate\Validation\Rules\Date || $value instanceof \Illuminate\Validation\Rules\Numeric || $value instanceof \Illuminate\Validation\Rules\StringRule) {
                    $rules = \array_merge($rules, \explode('|', (string) $value));
                } else {
                    $rules[] = $this->prepareRule($value, $attribute);
                }
            }
            return $rules;
        }
        /**
         * Prepare the given rule for the Validator.
         *
         * @param  mixed  $rule
         * @param  string  $attribute
         * @return mixed
         */
        protected function prepareRule($rule, $attribute)
        {
            if ($rule instanceof \Closure) {
                $rule = new \Illuminate\Validation\ClosureValidationRule($rule);
            }
            if ($rule instanceof \Illuminate\Contracts\Validation\InvokableRule || $rule instanceof \Illuminate\Contracts\Validation\ValidationRule) {
                $rule = \Illuminate\Validation\InvokableValidationRule::make($rule);
            }
            if (!\is_object($rule) || $rule instanceof \Illuminate\Contracts\Validation\Rule || $rule instanceof \Illuminate\Contracts\Validation\ParameterizedRule || $rule instanceof \Illuminate\Validation\Rules\Exists && $rule->queryConditions() || $rule instanceof \Illuminate\Validation\Rules\Unique && $rule->queryConditions()) {
                return $rule;
            }
            if ($rule instanceof \Illuminate\Contracts\Validation\CompilableRules) {
                return $rule->compile($attribute, $this->data[$attribute] ?? null, \Illuminate\Support\Arr::dot($this->data), $this->data)->rules[$attribute];
            }
            return (string) $rule;
        }
        /**
         * Define a set of rules that apply to each element in an array attribute.
         *
         * @param  array  $results
         * @param  string  $attribute
         * @param  string|array  $rules
         * @return array
         */
        protected function explodeWildcardRules($results, $attribute, $rules)
        {
            $pattern = \str_replace('\*', '[^\.]*', \preg_quote($attribute, '/'));
            $data = \Illuminate\Validation\ValidationData::initializeAndGatherData($attribute, $this->data);
            foreach ($data as $key => $value) {
                if (\Illuminate\Support\Str::startsWith($key, $attribute) || (bool) \preg_match('/^' . $pattern . '\z/', $key)) {
                    foreach ((array) $rules as $rule) {
                        if ($rule instanceof \Illuminate\Contracts\Validation\CompilableRules) {
                            $context = \Illuminate\Support\Arr::get($this->data, \Illuminate\Support\Str::beforeLast($key, '.'));
                            $compiled = $rule->compile($key, $value, $data, $context);
                            $this->implicitAttributes = \array_merge_recursive($compiled->implicitAttributes, $this->implicitAttributes, [$attribute => [$key]]);
                            foreach ($compiled->rules as $compiledAttribute => $compiledRules) {
                                $this->mergeRulesForAttributeInto($results, $compiledAttribute, $compiledRules);
                            }
                        } else {
                            $this->implicitAttributes[$attribute][] = $key;
                            $this->mergeRulesForAttributeInto($results, $key, $rule);
                        }
                    }
                }
            }
            return $results;
        }
        /**
         * Merge additional rules into a given attribute(s).
         *
         * @param  array  $results
         * @param  string|array  $attribute
         * @param  string|array  $rules
         * @return array
         */
        public function mergeRules($results, $attribute, $rules = [])
        {
            if (\is_array($attribute)) {
                foreach ((array) $attribute as $innerAttribute => $innerRules) {
                    $results = $this->mergeRulesForAttribute($results, $innerAttribute, $innerRules);
                }
                return $results;
            }
            return $this->mergeRulesForAttribute($results, $attribute, $rules);
        }
        /**
         * Merge additional rules into a given attribute.
         *
         * @param  array  $results
         * @param  string  $attribute
         * @param  string|array  $rules
         * @return array
         */
        protected function mergeRulesForAttribute($results, $attribute, $rules)
        {
            $this->mergeRulesForAttributeInto($results, $attribute, $rules);
            return $results;
        }
        /**
         * Merge additional rules into a given attribute by reference.
         *
         * @param  array  $results
         * @param  string  $attribute
         * @param  string|array  $rules
         * @return void
         */
        private function mergeRulesForAttributeInto(&$results, $attribute, $rules)
        {
            $merge = \head($this->explodeRules([$rules]));
            $results[$attribute] = \array_merge(isset($results[$attribute]) ? $this->explodeExplicitRule($results[$attribute], $attribute) : [], $merge);
        }
        /**
         * Extract the rule name and parameters from a rule.
         *
         * @param  array|string  $rule
         * @return array
         */
        public static function parse($rule)
        {
            if ($rule instanceof \Illuminate\Contracts\Validation\ParameterizedRule) {
                $rule = $rule->toArray();
            }
            if ($rule instanceof \Illuminate\Contracts\Validation\Rule || $rule instanceof \Illuminate\Contracts\Validation\CompilableRules) {
                return [$rule, []];
            }
            if (\is_array($rule)) {
                $rule = static::parseArrayRule($rule);
            } else {
                $rule = static::parseStringRule($rule);
            }
            $rule[0] = static::normalizeRule($rule[0]);
            return $rule;
        }
        /**
         * Parse an array based rule.
         *
         * @return array
         */
        protected static function parseArrayRule(array $rule)
        {
            return [\Illuminate\Support\Str::studly(\trim(\Illuminate\Support\Arr::get($rule, 0, ''))), \array_slice($rule, 1)];
        }
        /**
         * Parse a string based rule.
         *
         * @param  string  $rule
         * @return array
         */
        protected static function parseStringRule($rule)
        {
            $parameters = [];
            // The format for specifying validation rules and parameters follows an
            // easy {rule}:{parameters} formatting convention. For instance the
            // rule "Max:3" states that the value may only be three letters.
            if (\str_contains($rule, ':')) {
                [$rule, $parameter] = \explode(':', $rule, 2);
                $parameters = static::parseParameters($rule, $parameter);
            }
            return [\Illuminate\Support\Str::studly(\trim($rule)), $parameters];
        }
        /**
         * Parse a parameter list.
         *
         * @param  string  $rule
         * @param  string  $parameter
         * @return array
         */
        protected static function parseParameters($rule, $parameter)
        {
            return static::ruleIsRegex($rule) ? [$parameter] : \str_getcsv($parameter, escape: '\\');
        }
        /**
         * Determine if the rule is a regular expression.
         *
         * @param  string  $rule
         * @return bool
         */
        protected static function ruleIsRegex($rule)
        {
            return \in_array(\strtolower($rule), ['regex', 'not_regex', 'notregex'], true);
        }
        /**
         * Normalizes a rule so that we can accept short types.
         *
         * @param  string  $rule
         * @return string
         */
        protected static function normalizeRule($rule)
        {
            return match ($rule) {
                'Int' => 'Integer',
                'Bool' => 'Boolean',
                default => $rule,
            };
        }
        /**
         * Expand the conditional rules in the given array of rules.
         *
         * @param  array  $rules
         * @return array
         */
        public static function filterConditionalRules($rules, array $data = [])
        {
            static $elideCollection;
            if (static::class === self::class && \is_array($rules) && $elideCollection ??= \Elide\Runtime\DefinitionPlan::accepts(\Illuminate\Support\Collection::class, array('ArrayAccess' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Countable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/CanBeEscapedWhenCastToString.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\Jsonable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Jsonable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Collection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Collection.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\EnumeratesValues', 1 => 'Illuminate\Support\Traits\Macroable', 2 => 'Illuminate\Support\Traits\TransformsToResourceCollection'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Countable', 2 => 'Illuminate\Contracts\Support\Arrayable', 3 => 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString', 4 => 'Illuminate\Contracts\Support\Jsonable', 5 => 'Illuminate\Support\Enumerable', 6 => 'IteratorAggregate', 7 => 'JsonSerializable', 8 => 'Stringable', 9 => 'Traversable'), 'instantiable' => true), 'Illuminate\Support\Enumerable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Enumerable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Countable', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Support\Jsonable', 3 => 'IteratorAggregate', 4 => 'JsonSerializable', 5 => 'Stringable', 6 => 'Traversable'), 'instantiable' => false), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\EnumeratesValues' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Conditionable'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\TransformsToResourceCollection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/TransformsToResourceCollection.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'IteratorAggregate' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array(0 => 'Traversable')), 'JsonSerializable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Traversable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Support\Arr' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true))) && \Elide\Runtime\DefinitionPlan::accepts(\Illuminate\Support\Arr::class, array('ArrayAccess' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Countable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/CanBeEscapedWhenCastToString.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\Jsonable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Jsonable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Collection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Collection.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\EnumeratesValues', 1 => 'Illuminate\Support\Traits\Macroable', 2 => 'Illuminate\Support\Traits\TransformsToResourceCollection'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Countable', 2 => 'Illuminate\Contracts\Support\Arrayable', 3 => 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString', 4 => 'Illuminate\Contracts\Support\Jsonable', 5 => 'Illuminate\Support\Enumerable', 6 => 'IteratorAggregate', 7 => 'JsonSerializable', 8 => 'Stringable', 9 => 'Traversable'), 'instantiable' => true), 'Illuminate\Support\Enumerable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Enumerable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Countable', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Support\Jsonable', 3 => 'IteratorAggregate', 4 => 'JsonSerializable', 5 => 'Stringable', 6 => 'Traversable'), 'instantiable' => false), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\EnumeratesValues' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Conditionable'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\TransformsToResourceCollection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/TransformsToResourceCollection.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'IteratorAggregate' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array(0 => 'Traversable')), 'JsonSerializable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Traversable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Support\Arr' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true)))) {
                $elideSimple = true;
                $elideRules = [];
                foreach ($rules as $elideAttribute => $elideRule) {
                    if (\is_string($elideRule)) {
                        $elideRules[$elideAttribute] = $elideRule;
                        continue;
                    }
                    if (!\is_array($elideRule)) {
                        $elideSimple = false;
                        break;
                    }
                    foreach ($elideRule as $elideValue) {
                        if (!\is_string($elideValue)) {
                            $elideSimple = false;
                            break 2;
                        }
                    }
                    $elideRules[$elideAttribute] = \array_values($elideRule);
                }
                if ($elideSimple) {
                    return $elideRules;
                }
            }
            return (new \Illuminate\Support\Collection($rules))->mapWithKeys(function ($attributeRules, $attribute) use ($data) {
                if (!\is_array($attributeRules) && !$attributeRules instanceof \Illuminate\Validation\ConditionalRules) {
                    return [$attribute => $attributeRules];
                }
                if ($attributeRules instanceof \Illuminate\Validation\ConditionalRules) {
                    return [$attribute => $attributeRules->passes($data) ? \array_filter($attributeRules->rules($data)) : \array_filter($attributeRules->defaultRules($data))];
                }
                return [$attribute => (new \Illuminate\Support\Collection($attributeRules))->map(function ($rule) use ($data) {
                    if (!$rule instanceof \Illuminate\Validation\ConditionalRules) {
                        return [$rule];
                    }
                    return $rule->passes($data) ? $rule->rules($data) : $rule->defaultRules($data);
                })->filter()->flatten(1)->values()->all()];
            })->all();
        }
    }
}
