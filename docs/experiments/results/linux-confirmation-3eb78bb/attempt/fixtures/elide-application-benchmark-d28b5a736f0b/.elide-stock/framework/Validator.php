<?php

namespace Illuminate\Validation;

use BadMethodCallException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ImplicitRule;
use Illuminate\Contracts\Validation\Rule as RuleContract;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ValidatedInput;
use InvalidArgumentException;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\File\UploadedFile;
if (\Elide\Runtime\FrameworkOverlay::prepare('Illuminate\Validation\Validator', array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/Validator.php'), array(0 => 'Illuminate\Validation\Concerns\FormatsMessages', 1 => 'Illuminate\Validation\Concerns\ValidatesAttributes'), array('Illuminate\Contracts\Support\MessageProvider' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/MessageProvider.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Validation\Validator' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Validation/Validator.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Illuminate\Contracts\Support\MessageProvider'), 'instantiable' => false), 'Illuminate\Validation\Concerns\FormatsMessages' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/Concerns/FormatsMessages.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Validation\Concerns\ReplacesAttributes'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Validation\Concerns\ReplacesAttributes' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/Concerns/ReplacesAttributes.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Validation\Concerns\ValidatesAttributes' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/Concerns/ValidatesAttributes.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Validation\Validator' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/Validator.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Validation\Concerns\FormatsMessages', 1 => 'Illuminate\Validation\Concerns\ValidatesAttributes'), 'interfaces' => array(0 => 'Illuminate\Contracts\Support\MessageProvider', 1 => 'Illuminate\Contracts\Validation\Validator'), 'instantiable' => true)), array(0 => 'Illuminate\Contracts\Validation\Validator'))) {
    class Validator implements \Illuminate\Contracts\Validation\Validator
    {
        use \Illuminate\Validation\Concerns\FormatsMessages, \Illuminate\Validation\Concerns\ValidatesAttributes;
        /**
         * The Translator implementation.
         *
         * @var \Illuminate\Contracts\Translation\Translator
         */
        protected $translator;
        /**
         * The container instance.
         *
         * @var \Illuminate\Contracts\Container\Container
         */
        protected $container;
        /**
         * The Presence Verifier implementation.
         *
         * @var \Illuminate\Validation\PresenceVerifierInterface|null
         */
        protected $presenceVerifier;
        /**
         * The failed validation rules.
         *
         * @var array
         */
        protected $failedRules = [];
        /**
         * Attributes that should be excluded from the validated data.
         *
         * @var array<string, string>
         */
        protected $excludeAttributes = [];
        /**
         * The message bag instance.
         *
         * @var \Illuminate\Support\MessageBag
         */
        protected $messages;
        /**
         * The data under validation.
         *
         * @var array
         */
        protected $data;
        /**
         * The initial rules provided.
         *
         * @var array
         */
        protected $initialRules;
        /**
         * The rules to be applied to the data.
         *
         * @var array
         */
        protected $rules;
        /**
         * The current rule that is validating.
         *
         * @var string
         */
        protected $currentRule;
        /**
         * The array of wildcard attributes with their asterisks expanded.
         *
         * @var array
         */
        protected $implicitAttributes = [];
        /**
         * The cached sets of expanded wildcard attributes indexed by type and name.
         *
         * @var array|null
         */
        protected $implicitAttributeKeys;
        /**
         * The callback that should be used to format the attribute.
         *
         * @var callable|null
         */
        protected $implicitAttributesFormatter;
        /**
         * The cached data for the "distinct" rule.
         *
         * @var array
         */
        protected $distinctValues = [];
        /**
         * The cached groups of values for the "distinct" rule.
         *
         * @var array
         */
        protected $distinctValueGroups = [];
        /**
         * All of the registered "after" callbacks.
         *
         * @var array
         */
        protected $after = [];
        /**
         * The array of custom error messages.
         *
         * @var array
         */
        public $customMessages = [];
        /**
         * The array of fallback error messages.
         *
         * @var array
         */
        public $fallbackMessages = [];
        /**
         * The array of custom attribute names.
         *
         * @var array
         */
        public $customAttributes = [];
        /**
         * The array of custom displayable values.
         *
         * @var array
         */
        public $customValues = [];
        /**
         * Indicates if the validator should stop on the first rule failure.
         *
         * @var bool
         */
        protected $stopOnFirstFailure = false;
        /**
         * Indicates that unvalidated array keys should be excluded, even if the parent array was validated.
         *
         * @var bool
         */
        public $excludeUnvalidatedArrayKeys = false;
        /**
         * All of the custom validator extensions.
         *
         * @var array
         */
        public $extensions = [];
        /**
         * All of the custom replacer extensions.
         *
         * @var array
         */
        public $replacers = [];
        /**
         * The validation rules that may be applied to files.
         *
         * @var string[]
         */
        protected $fileRules = ['Between', 'Dimensions', 'Encoding', 'Extensions', 'File', 'Image', 'Max', 'Mimes', 'Mimetypes', 'Min', 'Size'];
        /**
         * The validation rules that imply the field is required.
         *
         * @var string[]
         */
        protected $implicitRules = ['Accepted', 'AcceptedIf', 'Declined', 'DeclinedIf', 'Filled', 'Missing', 'MissingIf', 'MissingUnless', 'MissingWith', 'MissingWithAll', 'Present', 'PresentIf', 'PresentUnless', 'PresentWith', 'PresentWithAll', 'Required', 'RequiredIf', 'RequiredIfAccepted', 'RequiredIfDeclined', 'RequiredUnless', 'RequiredWith', 'RequiredWithAll', 'RequiredWithout', 'RequiredWithoutAll'];
        /**
         * The validation rules which depend on other fields as parameters.
         *
         * @var string[]
         */
        protected $dependentRules = ['After', 'AfterOrEqual', 'Before', 'BeforeOrEqual', 'Confirmed', 'Different', 'ExcludeIf', 'ExcludeUnless', 'ExcludeWith', 'ExcludeWithout', 'Gt', 'Gte', 'Lt', 'Lte', 'AcceptedIf', 'DeclinedIf', 'RequiredIf', 'RequiredIfAccepted', 'RequiredIfDeclined', 'RequiredUnless', 'RequiredWith', 'RequiredWithAll', 'RequiredWithout', 'RequiredWithoutAll', 'PresentIf', 'PresentUnless', 'PresentWith', 'PresentWithAll', 'Prohibited', 'ProhibitedIf', 'ProhibitedIfAccepted', 'ProhibitedIfDeclined', 'ProhibitedUnless', 'Prohibits', 'MissingIf', 'MissingUnless', 'MissingWith', 'MissingWithAll', 'Same', 'Unique'];
        /**
         * The validation rules that can exclude an attribute.
         *
         * @var string[]
         */
        protected $excludeRules = ['Exclude', 'ExcludeIf', 'ExcludeUnless', 'ExcludeWith', 'ExcludeWithout'];
        /**
         * The size related validation rules.
         *
         * @var string[]
         */
        protected $sizeRules = ['Size', 'Between', 'Min', 'Max', 'Gt', 'Lt', 'Gte', 'Lte'];
        /**
         * The numeric related validation rules.
         *
         * @var string[]
         */
        protected $numericRules = ['Numeric', 'Integer', 'Decimal'];
        /**
         * The default numeric related validation rules.
         *
         * @var string[]
         */
        protected $defaultNumericRules = ['Numeric', 'Integer', 'Decimal'];
        /**
         * The current random hash for the validator.
         *
         * @var string|null
         */
        protected static $placeholderHash;
        /**
         * Indicates if DNS lookups performed by validation rules should be faked to always succeed.
         *
         * @var bool
         */
        protected static $fakeDnsLookups = false;
        /**
         * The exception to throw upon failure.
         *
         * @var class-string<\Illuminate\Validation\ValidationException>
         */
        protected $exception = \Illuminate\Validation\ValidationException::class;
        /**
         * The custom callback to determine if an exponent is within allowed range.
         *
         * @var callable|null
         */
        protected $ensureExponentWithinAllowedRangeUsing;
        /**
         * Create a new Validator instance.
         */
        public function __construct(\Illuminate\Contracts\Translation\Translator $translator, array $data, array $rules, array $messages = [], array $attributes = [])
        {
            if (!isset(static::$placeholderHash)) {
                static::$placeholderHash = \Illuminate\Support\Str::random();
            }
            $this->initialRules = $rules;
            $this->translator = $translator;
            $this->customMessages = $messages;
            $this->data = $this->parseData($data);
            $this->customAttributes = $attributes;
            $this->setRules($rules);
        }
        /**
         * Parse the data array, converting dots and asterisks.
         *
         * @return array
         */
        public function parseData(array $data)
        {
            static $__elide_inputHelpers;
            if ($__elide_inputHelpers === null) {
                $__elide_inputHelpers = true;
                foreach (['get_class', 'is_string', 'is_array', 'function_exists', 'strpbrk', 'str_replace'] as $__elide_native) {
                    try {
                        if (!(new \ReflectionFunction($__elide_native))->isInternal()) {
                            $__elide_inputHelpers = false;
                            break;
                        }
                    } catch (\ReflectionException) {
                        $__elide_inputHelpers = false;
                        break;
                    }
                }
            }
            if ($__elide_inputHelpers && \get_class($this) === self::class && isset(static::$placeholderHash) && \is_string(static::$placeholderHash) && !false && !false) {
                return $this->__elide_parseData($data, ['__dot__' . static::$placeholderHash, '__asterisk__' . static::$placeholderHash]);
            }
            $newData = [];
            foreach ($data as $key => $value) {
                if (\is_array($value)) {
                    $value = $this->parseData($value);
                }
                $key = \str_replace(['.', '*'], ['__dot__' . static::$placeholderHash, '__asterisk__' . static::$placeholderHash], $key);
                $newData[$key] = $value;
            }
            return $newData;
        }
        /**
         * Replace the placeholders used in data keys.
         *
         * @param  array  $data
         * @return array
         */
        protected function replacePlaceholders($data)
        {
            static $__elide_placeholderHelpers;
            if ($__elide_placeholderHelpers === null) {
                $__elide_placeholderHelpers = true;
                foreach (['get_class', 'is_string', 'is_array', 'function_exists', 'strpos', 'str_replace'] as $__elide_native) {
                    try {
                        if (!(new \ReflectionFunction($__elide_native))->isInternal()) {
                            $__elide_placeholderHelpers = false;
                            break;
                        }
                    } catch (\ReflectionException) {
                        $__elide_placeholderHelpers = false;
                        break;
                    }
                }
            }
            if ($__elide_placeholderHelpers && \get_class($this) === self::class && \is_array($data) && isset(static::$placeholderHash) && \is_string(static::$placeholderHash) && !false && !false) {
                return $this->__elide_replacePlaceholders($data, ['__dot__' . static::$placeholderHash, '__asterisk__' . static::$placeholderHash]);
            }
            $originalData = [];
            foreach ($data as $key => $value) {
                $originalData[$this->replacePlaceholderInString($key)] = \is_array($value) ? $this->replacePlaceholders($value) : $value;
            }
            return $originalData;
        }
        /**
         * Replace the placeholders in the given string.
         *
         * @return string
         */
        protected function replacePlaceholderInString(string $value)
        {
            return \str_replace(['__dot__' . static::$placeholderHash, '__asterisk__' . static::$placeholderHash], ['.', '*'], $value);
        }
        /**
         * Replace each field parameter dot placeholder with dot.
         *
         * @return array
         */
        protected function replaceDotPlaceholderInParameters(array $parameters)
        {
            return \array_map(function ($field) {
                return \str_replace('__dot__' . static::$placeholderHash, '.', $field);
            }, $parameters);
        }
        /**
         * Add an after validation callback.
         *
         * @param  callable|array|string  $callback
         * @return $this
         */
        public function after($callback)
        {
            if (\is_array($callback) && !\is_callable($callback)) {
                foreach ($callback as $rule) {
                    $this->after(\method_exists($rule, 'after') ? $rule->after(...) : $rule);
                }
                return $this;
            }
            $this->after[] = fn() => $callback($this);
            return $this;
        }
        /**
         * Determine if the data passes the validation rules.
         *
         * @return bool
         */
        public function passes()
        {
            if ($this->__elide_builtinSuccess()) {
                foreach ($this->after as $after) {
                    $after();
                }
                return $this->messages->isEmpty();
            }
            $this->messages = new \Illuminate\Support\MessageBag();
            [$this->distinctValues, $this->distinctValueGroups, $this->failedRules] = [[], [], []];
            // We'll spin through each rule, validating the attributes attached to that
            // rule. Any error messages will be added to the containers with each of
            // the other error messages, returning true if we don't have messages.
            foreach ($this->rules as $attribute => $rules) {
                if ($this->shouldBeExcluded($attribute)) {
                    $this->removeAttribute($attribute);
                    continue;
                }
                if ($this->stopOnFirstFailure && $this->messages->isNotEmpty()) {
                    break;
                }
                foreach ($rules as $rule) {
                    $this->validateAttribute($attribute, $rule);
                    if ($this->shouldBeExcluded($attribute)) {
                        break;
                    }
                    if ($this->shouldStopValidating($attribute)) {
                        break;
                    }
                }
            }
            foreach ($this->rules as $attribute => $rules) {
                if ($this->shouldBeExcluded($attribute)) {
                    $this->removeAttribute($attribute);
                }
            }
            // Here we will spin through all of the "after" hooks on this validator and
            // fire them off. This gives the callbacks a chance to perform all kinds
            // of other validation that needs to get wrapped up in this operation.
            foreach ($this->after as $after) {
                $after();
            }
            return $this->messages->isEmpty();
        }
        /**
         * Determine if the data fails the validation rules.
         *
         * @return bool
         */
        public function fails()
        {
            return !$this->passes();
        }
        /**
         * Execute the callback if the data passes the validation rules.
         *
         * @template TWhenReturnType
         *
         * @param  (callable($this): TWhenReturnType)  $callback
         * @param  (callable($this): TWhenReturnType)|null  $default
         * @return $this|TWhenReturnType
         */
        public function whenPasses(callable $callback, ?callable $default = null)
        {
            if ($this->passes()) {
                return $callback($this) ?? $this;
            } elseif ($default) {
                return $default($this) ?? $this;
            }
            return $this;
        }
        /**
         * Execute the callback if the data fails the validation rules.
         *
         * @template TWhenReturnType
         *
         * @param  (callable($this): TWhenReturnType)  $callback
         * @param  (callable($this): TWhenReturnType)|null  $default
         * @return $this|TWhenReturnType
         */
        public function whenFails(callable $callback, ?callable $default = null)
        {
            if ($this->fails()) {
                return $callback($this) ?? $this;
            } elseif ($default) {
                return $default($this) ?? $this;
            }
            return $this;
        }
        /**
         * Determine if the attribute should be excluded.
         *
         * @param  string  $attribute
         * @return bool
         */
        protected function shouldBeExcluded($attribute)
        {
            $prefix = '';
            foreach (\explode('.', $attribute) as $segment) {
                $prefix .= $segment;
                if (isset($this->excludeAttributes[$prefix])) {
                    return true;
                }
                $prefix .= '.';
            }
            return false;
        }
        /**
         * Remove the given attribute.
         *
         * @param  string  $attribute
         * @return void
         */
        protected function removeAttribute($attribute)
        {
            \Illuminate\Support\Arr::forget($this->data, $attribute);
            \Illuminate\Support\Arr::forget($this->rules, $attribute);
        }
        /**
         * Run the validator's rules against its data.
         *
         * @return array
         *
         * @throws \Illuminate\Validation\ValidationException
         */
        public function validate()
        {
            if ($this->fails()) {
                throw \is_string($this->exception) ? new $this->exception($this) : $this->exception;
            }
            return $this->validated();
        }
        /**
         * Run the validator's rules against its data.
         *
         * @return array
         *
         * @throws \Illuminate\Validation\ValidationException
         */
        public function validateWithBag(string $errorBag)
        {
            try {
                return $this->validate();
            } catch (\Illuminate\Validation\ValidationException $e) {
                $e->errorBag = $errorBag;
                throw $e;
            }
        }
        /**
         * Get a validated input container for the validated input.
         *
         * @param  array<int, string>|null  $keys
         * @return ($keys is array ? array<string, mixed> : \Illuminate\Support\ValidatedInput)
         *
         * @throws \Illuminate\Validation\ValidationException
         */
        public function safe(?array $keys = null)
        {
            return \is_array($keys) ? (new \Illuminate\Support\ValidatedInput($this->validated()))->only($keys) : new \Illuminate\Support\ValidatedInput($this->validated());
        }
        /**
         * Get the attributes and values that were validated.
         *
         * @return array
         *
         * @throws \Illuminate\Validation\ValidationException
         */
        public function validated()
        {
            if (!$this->messages) {
                $this->passes();
            }
            if ($this->messages->isNotEmpty()) {
                throw \is_string($this->exception) ? new $this->exception($this) : $this->exception;
            }
            $results = [];
            $missingValue = new \stdClass();
            $parentKeys = $this->excludeUnvalidatedArrayKeys ? $this->parentRuleKeys() : [];
            static $__elide_sdk;
            $__elide_arrays = \get_class($this) === self::class && isset($this->data) && \is_array($this->data) && \class_exists(\Illuminate\Support\Arr::class, false) && $__elide_sdk ??= \Elide\Runtime\DefinitionPlan::accepts(\Illuminate\Support\Arr::class, array('Illuminate\Support\Arr' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false))) && \Elide\Runtime\FunctionPlan::accepts('data_get', array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/helpers.php', 'start' => 75, 'end' => 125));
            if ($__elide_arrays) {
            }
            static $__elide_paths = [];
            foreach ($this->getRules() as $key => $rules) {
                $__elide_segments = null;
                if ($__elide_arrays) {
                    $__elide_segments = $__elide_paths[$key] ?? null;
                    if ($__elide_segments === null && \strlen((string) $key) <= 256 && \strpbrk((string) $key, '*\{') === false) {
                        $__elide_segments = \explode('.', (string) $key);
                        if (\count($__elide_paths) < 128) {
                            $__elide_paths[$key] = $__elide_segments;
                        }
                    }
                }
                if ($__elide_segments !== null) {
                    $value = $this->data;
                    foreach ($__elide_segments as $__elide_segment) {
                        if (!\is_array($value)) {
                            $value = \data_get($this->getData(), $key, $missingValue);
                            $__elide_arrays = false;
                            $__elide_segments = null;
                            break;
                        }
                        if (!\array_key_exists($__elide_segment, $value)) {
                            $value = \data_get($this->getData(), $key, $missingValue);
                            $__elide_arrays = false;
                            $__elide_segments = null;
                            break;
                        }
                        $value = $value[$__elide_segment];
                    }
                } else {
                    $value = \data_get($this->getData(), $key, $missingValue);
                    $__elide_arrays = false;
                }
                if ($this->excludeUnvalidatedArrayKeys && (\in_array('array', $rules) || \in_array('list', $rules)) && $value !== null && isset($parentKeys[$key])) {
                    continue;
                }
                if ($value !== $missingValue) {
                    if ($__elide_segments !== null) {
                        $__elide_target =& $results;
                        $__elide_last = \count($__elide_segments) - 1;
                        foreach ($__elide_segments as $__elide_index => $__elide_segment) {
                            if ($__elide_index === $__elide_last) {
                                $__elide_target[$__elide_segment] = $value;
                                break;
                            }
                            if (!isset($__elide_target[$__elide_segment]) || !\is_array($__elide_target[$__elide_segment])) {
                                $__elide_target[$__elide_segment] = [];
                            }
                            $__elide_target =& $__elide_target[$__elide_segment];
                        }
                        unset($__elide_target);
                    } else {
                        \Illuminate\Support\Arr::set($results, $key, $value);
                    }
                }
            }
            return $this->replacePlaceholders($results);
        }
        /**
         * Get the rule keys that have nested rules beneath them.
         *
         * @return array<string, true>
         */
        protected function parentRuleKeys()
        {
            $parentKeys = [];
            foreach (\array_keys($this->getRules()) as $key) {
                while (\str_contains($key, '.')) {
                    $key = \Illuminate\Support\Str::beforeLast($key, '.');
                    $parentKeys[$key] = true;
                }
            }
            return $parentKeys;
        }
        /**
         * Validate a given attribute against a rule.
         *
         * @param  string  $attribute
         * @param  string  $rule
         * @return void
         */
        protected function validateAttribute($attribute, $rule)
        {
            $this->currentRule = $rule;
            [$rule, $parameters] = \Illuminate\Validation\ValidationRuleParser::parse($rule);
            if ($rule === '') {
                return;
            }
            // First we will get the correct keys for the given attribute in case the field is nested in
            // an array. Then we determine if the given rule accepts other field names as parameters.
            // If so, we will replace any asterisks found in the parameters with the correct keys.
            if ($this->dependsOnOtherFields($rule)) {
                $parameters = $this->replaceDotInParameters($parameters);
                if ($keys = $this->getExplicitKeys($attribute)) {
                    $parameters = $this->replaceAsterisksInParameters($parameters, $keys);
                }
            }
            $value = $this->getValue($attribute);
            // If the attribute is a file, we will verify that the file upload was actually successful
            // and if it wasn't we will add a failure for the attribute. Files may not successfully
            // upload if they are too large based on PHP's settings so we will bail in this case.
            if ($value instanceof \Symfony\Component\HttpFoundation\File\UploadedFile && !$value->isValid() && $this->hasRule($attribute, \array_merge($this->fileRules, $this->implicitRules))) {
                return $this->addFailure($attribute, 'uploaded', []);
            }
            // If we have made it this far we will make sure the attribute is validatable and if it is
            // we will call the validation method with the attribute. If a method returns false the
            // attribute is invalid and we will add a failure message for this failing attribute.
            $validatable = $this->isValidatable($rule, $attribute, $value);
            if ($rule instanceof \Illuminate\Contracts\Validation\Rule) {
                return $validatable ? $this->validateUsingCustomRule($attribute, $value, $rule) : null;
            }
            $method = "validate{$rule}";
            $this->numericRules = $this->defaultNumericRules;
            if ($validatable && !match ($method) {
                'validateAccepted' => $this->validateAccepted($attribute, $value, $parameters, $this),
                'validateAcceptedIf' => $this->validateAcceptedIf($attribute, $value, $parameters, $this),
                'validateActiveUrl' => $this->validateActiveUrl($attribute, $value, $parameters, $this),
                'validateAfter' => $this->validateAfter($attribute, $value, $parameters, $this),
                'validateAfterOrEqual' => $this->validateAfterOrEqual($attribute, $value, $parameters, $this),
                'validateAlpha' => $this->validateAlpha($attribute, $value, $parameters, $this),
                'validateAlphaDash' => $this->validateAlphaDash($attribute, $value, $parameters, $this),
                'validateAlphaNum' => $this->validateAlphaNum($attribute, $value, $parameters, $this),
                'validateArray' => $this->validateArray($attribute, $value, $parameters, $this),
                'validateArrayKeys' => $this->validateArrayKeys($attribute, $value, $parameters, $this),
                'validateAscii' => $this->validateAscii($attribute, $value, $parameters, $this),
                'validateBail' => $this->validateBail($attribute, $value, $parameters, $this),
                'validateBase64' => $this->validateBase64($attribute, $value, $parameters, $this),
                'validateBefore' => $this->validateBefore($attribute, $value, $parameters, $this),
                'validateBeforeOrEqual' => $this->validateBeforeOrEqual($attribute, $value, $parameters, $this),
                'validateBetween' => $this->validateBetween($attribute, $value, $parameters, $this),
                'validateBoolean' => $this->validateBoolean($attribute, $value, $parameters, $this),
                'validateConfirmed' => $this->validateConfirmed($attribute, $value, $parameters, $this),
                'validateContains' => $this->validateContains($attribute, $value, $parameters, $this),
                'validateDate' => $this->validateDate($attribute, $value, $parameters, $this),
                'validateDateEquals' => $this->validateDateEquals($attribute, $value, $parameters, $this),
                'validateDateFormat' => $this->validateDateFormat($attribute, $value, $parameters, $this),
                'validateDecimal' => $this->validateDecimal($attribute, $value, $parameters, $this),
                'validateDeclined' => $this->validateDeclined($attribute, $value, $parameters, $this),
                'validateDeclinedIf' => $this->validateDeclinedIf($attribute, $value, $parameters, $this),
                'validateDifferent' => $this->validateDifferent($attribute, $value, $parameters, $this),
                'validateDigits' => $this->validateDigits($attribute, $value, $parameters, $this),
                'validateDigitsBetween' => $this->validateDigitsBetween($attribute, $value, $parameters, $this),
                'validateDimensions' => $this->validateDimensions($attribute, $value, $parameters, $this),
                'validateDistinct' => $this->validateDistinct($attribute, $value, $parameters, $this),
                'validateDoesntContain' => $this->validateDoesntContain($attribute, $value, $parameters, $this),
                'validateDoesntEndWith' => $this->validateDoesntEndWith($attribute, $value, $parameters, $this),
                'validateDoesntStartWith' => $this->validateDoesntStartWith($attribute, $value, $parameters, $this),
                'validateEmail' => $this->validateEmail($attribute, $value, $parameters, $this),
                'validateEncoding' => $this->validateEncoding($attribute, $value, $parameters, $this),
                'validateEndsWith' => $this->validateEndsWith($attribute, $value, $parameters, $this),
                'validateExclude' => $this->validateExclude($attribute, $value, $parameters, $this),
                'validateExcludeIf' => $this->validateExcludeIf($attribute, $value, $parameters, $this),
                'validateExcludeUnless' => $this->validateExcludeUnless($attribute, $value, $parameters, $this),
                'validateExcludeWith' => $this->validateExcludeWith($attribute, $value, $parameters, $this),
                'validateExcludeWithout' => $this->validateExcludeWithout($attribute, $value, $parameters, $this),
                'validateExists' => $this->validateExists($attribute, $value, $parameters, $this),
                'validateExtensions' => $this->validateExtensions($attribute, $value, $parameters, $this),
                'validateFile' => $this->validateFile($attribute, $value, $parameters, $this),
                'validateFilled' => $this->validateFilled($attribute, $value, $parameters, $this),
                'validateGt' => $this->validateGt($attribute, $value, $parameters, $this),
                'validateGte' => $this->validateGte($attribute, $value, $parameters, $this),
                'validateHexColor' => $this->validateHexColor($attribute, $value, $parameters, $this),
                'validateImage' => $this->validateImage($attribute, $value, $parameters, $this),
                'validateIn' => $this->validateIn($attribute, $value, $parameters, $this),
                'validateInArray' => $this->validateInArray($attribute, $value, $parameters, $this),
                'validateInArrayKeys' => $this->validateInArrayKeys($attribute, $value, $parameters, $this),
                'validateInteger' => $this->validateInteger($attribute, $value, $parameters, $this),
                'validateIp' => $this->validateIp($attribute, $value, $parameters, $this),
                'validateIpv4' => $this->validateIpv4($attribute, $value, $parameters, $this),
                'validateIpv6' => $this->validateIpv6($attribute, $value, $parameters, $this),
                'validateJson' => $this->validateJson($attribute, $value, $parameters, $this),
                'validateList' => $this->validateList($attribute, $value, $parameters, $this),
                'validateLowercase' => $this->validateLowercase($attribute, $value, $parameters, $this),
                'validateLt' => $this->validateLt($attribute, $value, $parameters, $this),
                'validateLte' => $this->validateLte($attribute, $value, $parameters, $this),
                'validateMacAddress' => $this->validateMacAddress($attribute, $value, $parameters, $this),
                'validateMax' => $this->validateMax($attribute, $value, $parameters, $this),
                'validateMaxDigits' => $this->validateMaxDigits($attribute, $value, $parameters, $this),
                'validateMimes' => $this->validateMimes($attribute, $value, $parameters, $this),
                'validateMimetypes' => $this->validateMimetypes($attribute, $value, $parameters, $this),
                'validateMin' => $this->validateMin($attribute, $value, $parameters, $this),
                'validateMinDigits' => $this->validateMinDigits($attribute, $value, $parameters, $this),
                'validateMissing' => $this->validateMissing($attribute, $value, $parameters, $this),
                'validateMissingIf' => $this->validateMissingIf($attribute, $value, $parameters, $this),
                'validateMissingUnless' => $this->validateMissingUnless($attribute, $value, $parameters, $this),
                'validateMissingWith' => $this->validateMissingWith($attribute, $value, $parameters, $this),
                'validateMissingWithAll' => $this->validateMissingWithAll($attribute, $value, $parameters, $this),
                'validateMultipleOf' => $this->validateMultipleOf($attribute, $value, $parameters, $this),
                'validateNotIn' => $this->validateNotIn($attribute, $value, $parameters, $this),
                'validateNotRegex' => $this->validateNotRegex($attribute, $value, $parameters, $this),
                'validateNullable' => $this->validateNullable($attribute, $value, $parameters, $this),
                'validateNumeric' => $this->validateNumeric($attribute, $value, $parameters, $this),
                'validatePresent' => $this->validatePresent($attribute, $value, $parameters, $this),
                'validatePresentIf' => $this->validatePresentIf($attribute, $value, $parameters, $this),
                'validatePresentUnless' => $this->validatePresentUnless($attribute, $value, $parameters, $this),
                'validatePresentWith' => $this->validatePresentWith($attribute, $value, $parameters, $this),
                'validatePresentWithAll' => $this->validatePresentWithAll($attribute, $value, $parameters, $this),
                'validateProhibited' => $this->validateProhibited($attribute, $value, $parameters, $this),
                'validateProhibitedIf' => $this->validateProhibitedIf($attribute, $value, $parameters, $this),
                'validateProhibitedIfAccepted' => $this->validateProhibitedIfAccepted($attribute, $value, $parameters, $this),
                'validateProhibitedIfDeclined' => $this->validateProhibitedIfDeclined($attribute, $value, $parameters, $this),
                'validateProhibitedUnless' => $this->validateProhibitedUnless($attribute, $value, $parameters, $this),
                'validateProhibits' => $this->validateProhibits($attribute, $value, $parameters, $this),
                'validateRegex' => $this->validateRegex($attribute, $value, $parameters, $this),
                'validateRequired' => $this->validateRequired($attribute, $value, $parameters, $this),
                'validateRequiredArrayKeys' => $this->validateRequiredArrayKeys($attribute, $value, $parameters, $this),
                'validateRequiredIf' => $this->validateRequiredIf($attribute, $value, $parameters, $this),
                'validateRequiredIfAccepted' => $this->validateRequiredIfAccepted($attribute, $value, $parameters, $this),
                'validateRequiredIfDeclined' => $this->validateRequiredIfDeclined($attribute, $value, $parameters, $this),
                'validateRequiredUnless' => $this->validateRequiredUnless($attribute, $value, $parameters, $this),
                'validateRequiredWith' => $this->validateRequiredWith($attribute, $value, $parameters, $this),
                'validateRequiredWithAll' => $this->validateRequiredWithAll($attribute, $value, $parameters, $this),
                'validateRequiredWithout' => $this->validateRequiredWithout($attribute, $value, $parameters, $this),
                'validateRequiredWithoutAll' => $this->validateRequiredWithoutAll($attribute, $value, $parameters, $this),
                'validateSame' => $this->validateSame($attribute, $value, $parameters, $this),
                'validateSize' => $this->validateSize($attribute, $value, $parameters, $this),
                'validateSometimes' => $this->validateSometimes($attribute, $value, $parameters, $this),
                'validateStartsWith' => $this->validateStartsWith($attribute, $value, $parameters, $this),
                'validateString' => $this->validateString($attribute, $value, $parameters, $this),
                'validateTimezone' => $this->validateTimezone($attribute, $value, $parameters, $this),
                'validateUlid' => $this->validateUlid($attribute, $value, $parameters, $this),
                'validateUnique' => $this->validateUnique($attribute, $value, $parameters, $this),
                'validateUppercase' => $this->validateUppercase($attribute, $value, $parameters, $this),
                'validateUrl' => $this->validateUrl($attribute, $value, $parameters, $this),
                'validateUuid' => $this->validateUuid($attribute, $value, $parameters, $this),
                'validateWithBag' => $this->validateWithBag($attribute, $value, $parameters, $this),
                default => $this->{$method}($attribute, $value, $parameters, $this),
            }) {
                $this->addFailure($attribute, $rule, $parameters);
            }
        }
        /**
         * Determine if the given rule depends on other fields.
         *
         * @param  string  $rule
         * @return bool
         */
        protected function dependsOnOtherFields($rule)
        {
            return \in_array($rule, $this->dependentRules);
        }
        /**
         * Get the explicit keys from an attribute flattened with dot notation.
         *
         * E.g. 'foo.1.bar.spark.baz' -> [1, 'spark'] for 'foo.*.bar.*.baz'
         *
         * @param  string  $attribute
         * @return array
         */
        protected function getExplicitKeys($attribute)
        {
            $pattern = \str_replace('\*', '([^\.]*)', \preg_quote($this->getPrimaryAttribute($attribute), '/'));
            if (\preg_match('/^' . $pattern . '/', $attribute, $keys)) {
                \array_shift($keys);
                return $keys;
            }
            return [];
        }
        /**
         * Get the primary attribute name.
         *
         * For example, if "name.0" is given, "name.*" will be returned.
         *
         * @param  string  $attribute
         * @return string
         */
        protected function getPrimaryAttribute($attribute)
        {
            foreach ($this->implicitAttributes as $unparsed => $parsed) {
                if (!isset($this->implicitAttributeKeys[$unparsed])) {
                    $this->implicitAttributeKeys[$unparsed] = [];
                    foreach ($parsed as $expanded) {
                        $this->implicitAttributeKeys[$unparsed][\gettype($expanded)][$expanded] = true;
                    }
                }
                if (isset($this->implicitAttributeKeys[$unparsed][\gettype($attribute)][$attribute])) {
                    return $unparsed;
                }
            }
            return $attribute;
        }
        /**
         * Replace each field parameter which has an escaped dot with the dot placeholder.
         *
         * @return array
         */
        protected function replaceDotInParameters(array $parameters)
        {
            return \array_map(function ($field) {
                return static::encodeAttributeWithPlaceholder((string) ($field ?? ''));
            }, $parameters);
        }
        /**
         * Replace each field parameter which has asterisks with the given keys.
         *
         * @return array
         */
        protected function replaceAsterisksInParameters(array $parameters, array $keys)
        {
            return \array_map(function ($field) use ($keys) {
                return \vsprintf(\str_replace('*', '%s', $field), $keys);
            }, $parameters);
        }
        /**
         * Determine if the attribute is validatable.
         *
         * @param  object|string  $rule
         * @param  string  $attribute
         * @param  mixed  $value
         * @return bool
         */
        protected function isValidatable($rule, $attribute, $value)
        {
            if (\in_array($rule, $this->excludeRules)) {
                return true;
            }
            return $this->presentOrRuleIsImplicit($rule, $attribute, $value) && $this->passesOptionalCheck($attribute) && $this->isNotNullIfMarkedAsNullable($rule, $attribute) && $this->hasNotFailedPreviousRuleIfPresenceRule($rule, $attribute);
        }
        /**
         * Determine if the field is present, or the rule implies required.
         *
         * @param  object|string  $rule
         * @param  string  $attribute
         * @param  mixed  $value
         * @return bool
         */
        protected function presentOrRuleIsImplicit($rule, $attribute, $value)
        {
            if (\is_string($value) && \trim($value) === '') {
                return $this->isImplicit($rule);
            }
            return $this->validatePresent($attribute, $value) || $this->isImplicit($rule);
        }
        /**
         * Determine if a given rule implies the attribute is required.
         *
         * @param  object|string  $rule
         * @return bool
         */
        protected function isImplicit($rule)
        {
            return $rule instanceof \Illuminate\Contracts\Validation\ImplicitRule || \in_array($rule, $this->implicitRules);
        }
        /**
         * Determine if the attribute passes any optional check.
         *
         * @param  string  $attribute
         * @return bool
         */
        protected function passesOptionalCheck($attribute)
        {
            if (!$this->hasRule($attribute, ['Sometimes'])) {
                return true;
            }
            $data = \Illuminate\Validation\ValidationData::initializeAndGatherData($attribute, $this->data);
            return \array_key_exists($attribute, $data) || \array_key_exists($attribute, $this->data);
        }
        /**
         * Determine if the attribute fails the nullable check.
         *
         * @param  string  $rule
         * @param  string  $attribute
         * @return bool
         */
        protected function isNotNullIfMarkedAsNullable($rule, $attribute)
        {
            if ($this->isImplicit($rule) || !$this->hasRule($attribute, ['Nullable'])) {
                return true;
            }
            return !\is_null(\Illuminate\Support\Arr::get($this->data, $attribute, 0));
        }
        /**
         * Determine if it's a necessary presence validation.
         *
         * This is to avoid possible database type comparison errors.
         *
         * @param  string  $rule
         * @param  string  $attribute
         * @return bool
         */
        protected function hasNotFailedPreviousRuleIfPresenceRule($rule, $attribute)
        {
            return \in_array($rule, ['Unique', 'Exists']) ? !$this->messages->has($attribute) : true;
        }
        /**
         * Validate an attribute using a custom rule object.
         *
         * @param  string  $attribute
         * @param  mixed  $value
         * @param  \Illuminate\Contracts\Validation\Rule  $rule
         * @return void
         */
        protected function validateUsingCustomRule($attribute, $value, $rule)
        {
            $originalAttribute = $this->replacePlaceholderInString($attribute);
            $attribute = match (true) {
                $rule instanceof \Illuminate\Validation\Rules\Email => $attribute,
                $rule instanceof \Illuminate\Validation\Rules\File => $attribute,
                $rule instanceof \Illuminate\Validation\Rules\Password => $attribute,
                default => $originalAttribute,
            };
            $value = \is_array($value) ? $this->replacePlaceholders($value) : $value;
            if ($rule instanceof \Illuminate\Contracts\Validation\ValidatorAwareRule) {
                if ($attribute !== $originalAttribute) {
                    $this->addCustomAttributes([$attribute => $this->customAttributes[$originalAttribute] ?? $originalAttribute]);
                }
                $rule->setValidator($this);
            }
            if ($rule instanceof \Illuminate\Contracts\Validation\DataAwareRule) {
                $rule->setData($this->data);
            }
            if (!$rule->passes($attribute, $value)) {
                $ruleClass = $rule instanceof \Illuminate\Validation\InvokableValidationRule ? \get_class($rule->invokable()) : $rule::class;
                $this->failedRules[$originalAttribute][$ruleClass] = [];
                $messages = $this->getFromLocalArray($originalAttribute, $ruleClass) ?? $rule->message();
                $messages = $messages ? (array) $messages : [$ruleClass];
                foreach ($messages as $key => $message) {
                    $key = \is_string($key) ? $key : $originalAttribute;
                    $this->messages->add($key, $this->makeReplacements($message, $key, $ruleClass, []));
                }
            }
        }
        /**
         * Check if we should stop further validations on a given attribute.
         *
         * @param  string  $attribute
         * @return bool
         */
        protected function shouldStopValidating($attribute)
        {
            $cleanedAttribute = $this->replacePlaceholderInString($attribute);
            if ($this->hasRule($attribute, ['Bail'])) {
                return $this->messages->has($cleanedAttribute);
            }
            if (isset($this->failedRules[$cleanedAttribute]) && \array_key_exists('uploaded', $this->failedRules[$cleanedAttribute])) {
                return true;
            }
            // In case the attribute has any rule that indicates that the field is required
            // and that rule already failed then we should stop validation at this point
            // as now there is no point in calling other rules with this field empty.
            return $this->hasRule($attribute, $this->implicitRules) && isset($this->failedRules[$cleanedAttribute]) && \array_intersect(\array_keys($this->failedRules[$cleanedAttribute]), $this->implicitRules);
        }
        /**
         * Add a failed rule and error message to the collection.
         *
         * @param  string  $attribute
         * @param  string  $rule
         * @param  array  $parameters
         * @return void
         */
        public function addFailure($attribute, $rule, $parameters = [])
        {
            if (!$this->messages) {
                $this->passes();
            }
            $attributeWithPlaceholders = $attribute;
            $attribute = $this->replacePlaceholderInString($attribute);
            if (\in_array($rule, $this->excludeRules)) {
                return $this->excludeAttribute($attribute);
            }
            if ($this->dependsOnOtherFields($rule)) {
                $parameters = $this->replaceDotPlaceholderInParameters($parameters);
            }
            $this->messages->add($attribute, $this->makeReplacements($this->getMessage($attributeWithPlaceholders, $rule), $attribute, $rule, $parameters));
            $this->failedRules[$attribute][$rule] = $parameters;
        }
        /**
         * Add the given attribute to the list of excluded attributes.
         *
         * @return void
         */
        protected function excludeAttribute(string $attribute)
        {
            $this->excludeAttributes[$attribute] = $attribute;
        }
        /**
         * Returns the data which was valid.
         *
         * @return array
         */
        public function valid()
        {
            if (!$this->messages) {
                $this->passes();
            }
            return \array_diff_key($this->data, $this->attributesThatHaveMessages());
        }
        /**
         * Returns the data which was invalid.
         *
         * @return array
         */
        public function invalid()
        {
            if (!$this->messages) {
                $this->passes();
            }
            $invalid = \array_intersect_key($this->data, $this->attributesThatHaveMessages());
            $result = [];
            $failed = \Illuminate\Support\Arr::only(\Illuminate\Support\Arr::dot($invalid), \array_keys($this->failed()));
            foreach ($failed as $key => $failure) {
                \Illuminate\Support\Arr::set($result, $key, $failure);
            }
            return $result;
        }
        /**
         * Generate an array of all attributes that have messages.
         *
         * @return array
         */
        protected function attributesThatHaveMessages()
        {
            return (new \Illuminate\Support\Collection($this->messages()->toArray()))->map(fn($message, $key) => \explode('.', $key)[0])->unique()->flip()->all();
        }
        /**
         * Get the failed validation rules.
         *
         * @return array
         */
        public function failed()
        {
            return $this->failedRules;
        }
        /**
         * Get the message container for the validator.
         *
         * @return \Illuminate\Support\MessageBag
         */
        public function messages()
        {
            if (!$this->messages) {
                $this->passes();
            }
            return $this->messages;
        }
        /**
         * An alternative more semantic shortcut to the message container.
         *
         * @return \Illuminate\Support\MessageBag
         */
        public function errors()
        {
            return $this->messages();
        }
        /**
         * Get the messages for the instance.
         *
         * @return \Illuminate\Support\MessageBag
         */
        public function getMessageBag()
        {
            return $this->messages();
        }
        /**
         * Determine if the given attribute has a rule in the given set.
         *
         * @param  string  $attribute
         * @param  string|array  $rules
         * @return bool
         */
        public function hasRule($attribute, $rules)
        {
            return !\is_null($this->getRule($attribute, $rules));
        }
        /**
         * Get a rule and its parameters for a given attribute.
         *
         * @param  string  $attribute
         * @param  string|array  $rules
         * @return array|null
         */
        protected function getRule($attribute, $rules)
        {
            if (!\array_key_exists($attribute, $this->rules)) {
                return;
            }
            $rules = (array) $rules;
            foreach ($this->rules[$attribute] as $rule) {
                [$rule, $parameters] = \Illuminate\Validation\ValidationRuleParser::parse($rule);
                if (\in_array($rule, $rules)) {
                    return [$rule, $parameters];
                }
            }
        }
        /**
         * Get the data under validation.
         *
         * @return array
         */
        public function attributes()
        {
            return $this->getData();
        }
        /**
         * Get the data under validation.
         *
         * @return array
         */
        public function getData()
        {
            return $this->data;
        }
        /**
         * Set the data under validation.
         *
         * @return $this
         */
        public function setData(array $data)
        {
            $this->data = $this->parseData($data);
            $this->setRules($this->initialRules);
            return $this;
        }
        /**
         * Get the value of a given attribute.
         *
         * @param  string  $attribute
         * @return mixed
         */
        public function getValue($attribute)
        {
            return \Illuminate\Support\Arr::get($this->data, $attribute);
        }
        /**
         * Set the value of a given attribute.
         *
         * @param  string  $attribute
         * @param  mixed  $value
         * @return void
         */
        public function setValue($attribute, $value)
        {
            \Illuminate\Support\Arr::set($this->data, $attribute, $value);
        }
        /**
         * Get the validation rules.
         *
         * @return array
         */
        public function getRules()
        {
            return $this->rules;
        }
        /**
         * Get the validation rules with key placeholders removed.
         *
         * @return array
         */
        public function getRulesWithoutPlaceholders()
        {
            return (new \Illuminate\Support\Collection($this->rules))->mapWithKeys(fn($value, $key) => [static::decodeAttributeWithPlaceholder($key) => $value])->all();
        }
        /**
         * Set the validation rules.
         *
         * @return $this
         */
        public function setRules(array $rules)
        {
            static $__elide_sdk;
            if (\get_class($this) === self::class && \class_exists('Illuminate\Support\Collection', false) && \class_exists('Illuminate\Support\Arr', false) && $__elide_sdk ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Collection', array('ArrayAccess' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Countable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/CanBeEscapedWhenCastToString.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\Jsonable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Jsonable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Collection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Collection.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\EnumeratesValues', 1 => 'Illuminate\Support\Traits\Macroable', 2 => 'Illuminate\Support\Traits\TransformsToResourceCollection'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Countable', 2 => 'Illuminate\Contracts\Support\Arrayable', 3 => 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString', 4 => 'Illuminate\Contracts\Support\Jsonable', 5 => 'Illuminate\Support\Enumerable', 6 => 'IteratorAggregate', 7 => 'JsonSerializable', 8 => 'Stringable', 9 => 'Traversable'), 'instantiable' => true), 'Illuminate\Support\Enumerable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Enumerable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Countable', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Support\Jsonable', 3 => 'IteratorAggregate', 4 => 'JsonSerializable', 5 => 'Stringable', 6 => 'Traversable'), 'instantiable' => false), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\EnumeratesValues' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Conditionable'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\TransformsToResourceCollection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/TransformsToResourceCollection.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'IteratorAggregate' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array(0 => 'Traversable')), 'JsonSerializable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Traversable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Arr', array('Illuminate\Support\Arr' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false)))) {
                $__elide_plain = true;
                if ($__elide_plain) {
                    foreach ($rules as $__elide_value) {
                        if (\is_string($__elide_value)) {
                            continue;
                        }
                        if (!\is_array($__elide_value)) {
                            $__elide_plain = false;
                            break;
                        }
                        foreach ($__elide_value as $__elide_rule) {
                            if (!\is_string($__elide_rule)) {
                                $__elide_plain = false;
                                break 2;
                            }
                        }
                    }
                }
                if ($__elide_plain) {
                    $__elide_rules = [];
                    foreach ($rules as $__elide_key => $__elide_value) {
                        $__elide_rules[static::encodeAttributeWithPlaceholder($__elide_key)] = $__elide_value;
                    }
                    $this->initialRules = $__elide_rules;
                    $this->rules = [];
                    $this->addRules($__elide_rules);
                    return $this;
                }
            }
            $rules = (new \Illuminate\Support\Collection($rules))->mapWithKeys(function ($value, $key) {
                return [static::encodeAttributeWithPlaceholder($key) => $value];
            })->toArray();
            $this->initialRules = $rules;
            $this->rules = [];
            $this->addRules($rules);
            return $this;
        }
        /**
         * Append new validation rules to the validator.
         *
         * @return $this
         */
        public function appendRules(array $rules)
        {
            $rules = (new \Illuminate\Support\Collection($rules))->map(function ($value) {
                return \is_string($value) ? \explode('|', $value) : $value;
            })->all();
            return $this->setRules(\array_merge_recursive($this->getRulesWithoutPlaceholders(), $rules));
        }
        /**
         * Parse the given rules and merge them into current rules.
         *
         * @internal
         *
         * @param  array  $rules
         * @return void
         */
        public function addRules($rules)
        {
            static $__elide_sdk;
            if (\get_class($this) === self::class && \is_array($rules) && isset($this->data, $this->rules, $this->implicitAttributes) && \is_array($this->data) && \is_array($this->rules) && \is_array($this->implicitAttributes) && \preg_last_error() === \PREG_NO_ERROR && (int) \ini_get('pcre.backtrack_limit') >= 100000 && (int) \ini_get('pcre.recursion_limit') >= 10000 && \class_exists('Illuminate\Support\UndefinedValue', false) && \class_exists('Illuminate\Validation\ValidationRuleParser', false) && \class_exists('Illuminate\Validation\ValidationData', false) && \class_exists('Illuminate\Support\Arr', false) && \class_exists('Illuminate\Support\Str', false) && \class_exists('Illuminate\Support\Collection', false) && \trait_exists('Illuminate\Support\Traits\EnumeratesValues', false) && $__elide_sdk ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\UndefinedValue', array('Illuminate\Support\UndefinedValue' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/UndefinedValue.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'JsonSerializable'), 'instantiable' => true), 'JsonSerializable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Validation\ValidationRuleParser', array('Illuminate\Validation\ValidationRuleParser' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidationRuleParser.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Validation\ValidationData', array('Illuminate\Validation\ValidationData' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidationData.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Arr', array('Illuminate\Support\Arr' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Str', array('Illuminate\Support\Str' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Str.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Collection', array('ArrayAccess' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Countable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/CanBeEscapedWhenCastToString.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\Jsonable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Jsonable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Collection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Collection.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\EnumeratesValues', 1 => 'Illuminate\Support\Traits\Macroable', 2 => 'Illuminate\Support\Traits\TransformsToResourceCollection'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Countable', 2 => 'Illuminate\Contracts\Support\Arrayable', 3 => 'Illuminate\Contracts\Support\CanBeEscapedWhenCastToString', 4 => 'Illuminate\Contracts\Support\Jsonable', 5 => 'Illuminate\Support\Enumerable', 6 => 'IteratorAggregate', 7 => 'JsonSerializable', 8 => 'Stringable', 9 => 'Traversable'), 'instantiable' => true), 'Illuminate\Support\Enumerable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Enumerable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Countable', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Support\Jsonable', 3 => 'IteratorAggregate', 4 => 'JsonSerializable', 5 => 'Stringable', 6 => 'Traversable'), 'instantiable' => false), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\EnumeratesValues' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Conditionable'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\TransformsToResourceCollection' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/TransformsToResourceCollection.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'IteratorAggregate' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array(0 => 'Traversable')), 'JsonSerializable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Traversable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Traits\EnumeratesValues', array('Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\EnumeratesValues' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Conditionable'), 'interfaces' => array(), 'instantiable' => false))) && \Elide\Runtime\FunctionPlan::accepts('head', array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/helpers.php', 'start' => 233, 'end' => 236)) && \Elide\Runtime\FunctionPlan::accepts('data_set', array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/helpers.php', 'start' => 138, 'end' => 187))) {
                $__elide_plain = true;
                if ($__elide_plain) {
                    foreach ($rules as $__elide_attribute => $__elide_rule) {
                        if (\ReflectionReference::fromArrayElement($rules, $__elide_attribute) !== null || !\is_string($__elide_rule) || !\is_string($__elide_attribute) || !$this->__elide_plainWildcardAttribute($__elide_attribute)) {
                            $__elide_plain = false;
                            break;
                        }
                    }
                }
                if ($__elide_plain && $this->__elide_plainWildcardData($this->data)) {
                    $__elide_expanded = $rules;
                    $__elide_implicit = [];
                    foreach ($rules as $__elide_attribute => $__elide_rule) {
                        $__elide_values = \explode('|', $__elide_rule);
                        if (!\str_contains($__elide_attribute, '*')) {
                            $__elide_expanded[$__elide_attribute] = $__elide_values;
                            continue;
                        }
                        $__elide_keys = [];
                        if (!$this->__elide_wildcardKeys($this->data, \explode('.', $__elide_attribute), 0, '', $__elide_keys)) {
                            $__elide_plain = false;
                            break;
                        }
                        foreach ($__elide_keys as $__elide_key) {
                            $__elide_current = $__elide_expanded[$__elide_key] ?? [];
                            if (\is_string($__elide_current)) {
                                $__elide_current = \explode('|', $__elide_current);
                            }
                            $__elide_expanded[$__elide_key] = \array_merge($__elide_current, $__elide_values);
                            $__elide_implicit[$__elide_attribute][] = $__elide_key;
                        }
                        unset($__elide_expanded[$__elide_attribute]);
                    }
                    if ($__elide_plain) {
                        foreach ($__elide_expanded as $__elide_key => $__elide_rule) {
                            if (isset($this->rules[$__elide_key]) && !\is_array($this->rules[$__elide_key])) {
                                $__elide_plain = false;
                                break;
                            }
                        }
                    }
                    if ($__elide_plain) {
                        foreach ($__elide_expanded as $__elide_key => $__elide_rule) {
                            $this->rules[$__elide_key] = \array_merge($this->rules[$__elide_key] ?? [], $__elide_rule);
                        }
                        $this->implicitAttributes = \array_merge($this->implicitAttributes, $__elide_implicit);
                        $this->implicitAttributeKeys = null;
                        return;
                    }
                }
            }
            // The primary purpose of this parser is to expand any "*" rules to the all
            // of the explicit rules needed for the given data. For example the rule
            // names.* would get expanded to names.0, names.1, etc. for this data.
            $response = (new \Illuminate\Validation\ValidationRuleParser($this->data))->explode(\Illuminate\Validation\ValidationRuleParser::filterConditionalRules($rules, $this->data));
            foreach ($response->rules as $key => $rule) {
                $this->rules[$key] = \array_merge($this->rules[$key] ?? [], $rule);
            }
            $this->implicitAttributes = \array_merge($this->implicitAttributes, $response->implicitAttributes);
            $this->implicitAttributeKeys = null;
        }
        /**
         * Add conditions to a given field based on a Closure.
         *
         * @param  string|array  $attribute
         * @param  string|array  $rules
         * @return $this
         */
        public function sometimes($attribute, $rules, callable $callback)
        {
            $payload = new \Illuminate\Support\Fluent($this->data);
            foreach ((array) $attribute as $key) {
                $response = (new \Illuminate\Validation\ValidationRuleParser($this->data))->explode([$key => $rules]);
                $this->implicitAttributes = \array_merge($response->implicitAttributes, $this->implicitAttributes);
                $this->implicitAttributeKeys = null;
                foreach ($response->rules as $ruleKey => $ruleValue) {
                    if ($callback($payload, $this->dataForSometimesIteration($ruleKey, !\str_ends_with($key, '.*')))) {
                        $this->addRules([static::encodeAttributeWithPlaceholder($ruleKey) => $ruleValue]);
                    }
                }
            }
            return $this;
        }
        /**
         * Get the data that should be injected into the iteration of a wildcard "sometimes" callback.
         *
         * @return \Illuminate\Support\Fluent|mixed
         */
        private function dataForSometimesIteration(string $attribute, bool $removeLastSegmentOfAttribute)
        {
            $lastSegmentOfAttribute = \strrchr($attribute, '.');
            $attribute = $lastSegmentOfAttribute && $removeLastSegmentOfAttribute ? \Illuminate\Support\Str::replaceLast($lastSegmentOfAttribute, '', $attribute) : $attribute;
            return \is_array($data = \data_get($this->data, $attribute)) ? new \Illuminate\Support\Fluent($data) : $data;
        }
        /**
         * Instruct the validator to stop validating after the first rule failure.
         *
         * @param  bool  $stopOnFirstFailure
         * @return $this
         */
        public function stopOnFirstFailure($stopOnFirstFailure = true)
        {
            $this->stopOnFirstFailure = $stopOnFirstFailure;
            return $this;
        }
        /**
         * Register an array of custom validator extensions.
         *
         * @return void
         */
        public function addExtensions(array $extensions)
        {
            if ($extensions) {
                $keys = \array_map(\Illuminate\Support\Str::snake(...), \array_keys($extensions));
                $extensions = \array_combine($keys, \array_values($extensions));
            }
            $this->extensions = \array_merge($this->extensions, $extensions);
        }
        /**
         * Register an array of custom implicit validator extensions.
         *
         * @return void
         */
        public function addImplicitExtensions(array $extensions)
        {
            $this->addExtensions($extensions);
            foreach ($extensions as $rule => $extension) {
                $this->implicitRules[] = \Illuminate\Support\Str::studly($rule);
            }
        }
        /**
         * Register an array of custom dependent validator extensions.
         *
         * @return void
         */
        public function addDependentExtensions(array $extensions)
        {
            $this->addExtensions($extensions);
            foreach ($extensions as $rule => $extension) {
                $this->dependentRules[] = \Illuminate\Support\Str::studly($rule);
            }
        }
        /**
         * Register a custom validator extension.
         *
         * @param  string  $rule
         * @param  \Closure|string  $extension
         * @return void
         */
        public function addExtension($rule, $extension)
        {
            $this->extensions[\Illuminate\Support\Str::snake($rule)] = $extension;
        }
        /**
         * Register a custom implicit validator extension.
         *
         * @param  string  $rule
         * @param  \Closure|string  $extension
         * @return void
         */
        public function addImplicitExtension($rule, $extension)
        {
            $this->addExtension($rule, $extension);
            $this->implicitRules[] = \Illuminate\Support\Str::studly($rule);
        }
        /**
         * Register a custom dependent validator extension.
         *
         * @param  string  $rule
         * @param  \Closure|string  $extension
         * @return void
         */
        public function addDependentExtension($rule, $extension)
        {
            $this->addExtension($rule, $extension);
            $this->dependentRules[] = \Illuminate\Support\Str::studly($rule);
        }
        /**
         * Register an array of custom validator message replacers.
         *
         * @return void
         */
        public function addReplacers(array $replacers)
        {
            if ($replacers) {
                $keys = \array_map(\Illuminate\Support\Str::snake(...), \array_keys($replacers));
                $replacers = \array_combine($keys, \array_values($replacers));
            }
            $this->replacers = \array_merge($this->replacers, $replacers);
        }
        /**
         * Register a custom validator message replacer.
         *
         * @param  string  $rule
         * @param  \Closure|string  $replacer
         * @return void
         */
        public function addReplacer($rule, $replacer)
        {
            $this->replacers[\Illuminate\Support\Str::snake($rule)] = $replacer;
        }
        /**
         * Set the custom messages for the validator.
         *
         * @return $this
         */
        public function setCustomMessages(array $messages)
        {
            $this->customMessages = \array_merge($this->customMessages, $messages);
            return $this;
        }
        /**
         * Set the custom attributes on the validator.
         *
         * @return $this
         */
        public function setAttributeNames(array $attributes)
        {
            $this->customAttributes = $attributes;
            return $this;
        }
        /**
         * Add custom attributes to the validator.
         *
         * @return $this
         */
        public function addCustomAttributes(array $attributes)
        {
            $this->customAttributes = \array_merge($this->customAttributes, $attributes);
            return $this;
        }
        /**
         * Set the callback that used to format an implicit attribute.
         *
         * @return $this
         */
        public function setImplicitAttributesFormatter(?callable $formatter = null)
        {
            $this->implicitAttributesFormatter = $formatter;
            return $this;
        }
        /**
         * Set the custom values on the validator.
         *
         * @return $this
         */
        public function setValueNames(array $values)
        {
            $this->customValues = $values;
            return $this;
        }
        /**
         * Add the custom values for the validator.
         *
         * @return $this
         */
        public function addCustomValues(array $customValues)
        {
            $this->customValues = \array_merge($this->customValues, $customValues);
            return $this;
        }
        /**
         * Set the fallback messages for the validator.
         *
         * @return void
         */
        public function setFallbackMessages(array $messages)
        {
            $this->fallbackMessages = $messages;
        }
        /**
         * Get the Presence Verifier implementation.
         *
         * @param  string|null  $connection
         * @return \Illuminate\Validation\PresenceVerifierInterface
         *
         * @throws \RuntimeException
         */
        public function getPresenceVerifier($connection = null)
        {
            if (!isset($this->presenceVerifier)) {
                throw new \RuntimeException('Presence verifier has not been set.');
            }
            if ($this->presenceVerifier instanceof \Illuminate\Validation\DatabasePresenceVerifierInterface) {
                $this->presenceVerifier->setConnection($connection);
            }
            return $this->presenceVerifier;
        }
        /**
         * Set the Presence Verifier implementation.
         *
         * @return void
         */
        public function setPresenceVerifier(\Illuminate\Validation\PresenceVerifierInterface $presenceVerifier)
        {
            $this->presenceVerifier = $presenceVerifier;
        }
        /**
         * Get the exception to throw upon failed validation.
         *
         * @return class-string<\Illuminate\Validation\ValidationException>
         */
        public function getException()
        {
            return $this->exception;
        }
        /**
         * Set the exception to throw upon failed validation.
         *
         * @param  class-string<\Illuminate\Validation\ValidationException>  $exception
         * @return $this
         *
         * @throws \InvalidArgumentException
         */
        public function setException($exception)
        {
            if (!\is_a($exception, \Illuminate\Validation\ValidationException::class, true)) {
                throw new \InvalidArgumentException(\sprintf('Exception [%s] is invalid. It must extend [%s].', $exception, \Illuminate\Validation\ValidationException::class));
            }
            $this->exception = $exception;
            return $this;
        }
        /**
         * Ensure exponents are within range using the given callback.
         *
         * @param  callable(int, string, mixed): mixed  $callback
         * @return $this
         */
        public function ensureExponentWithinAllowedRangeUsing($callback)
        {
            $this->ensureExponentWithinAllowedRangeUsing = $callback;
            return $this;
        }
        /**
         * Get the Translator implementation.
         *
         * @return \Illuminate\Contracts\Translation\Translator
         */
        public function getTranslator()
        {
            return $this->translator;
        }
        /**
         * Set the Translator implementation.
         *
         * @return void
         */
        public function setTranslator(\Illuminate\Contracts\Translation\Translator $translator)
        {
            $this->translator = $translator;
        }
        /**
         * Set the IoC container instance.
         *
         * @return void
         */
        public function setContainer(\Illuminate\Contracts\Container\Container $container)
        {
            $this->container = $container;
        }
        /**
         * Call a custom validator extension.
         *
         * @param  string  $rule
         * @param  array  $parameters
         * @return bool|null
         */
        protected function callExtension($rule, $parameters)
        {
            $callback = $this->extensions[$rule];
            if (\is_callable($callback)) {
                return $callback(...\array_values($parameters));
            } elseif (\is_string($callback)) {
                return $this->callClassBasedExtension($callback, $parameters);
            }
        }
        /**
         * Call a class based validator extension.
         *
         * @param  string  $callback
         * @param  array  $parameters
         * @return bool
         */
        protected function callClassBasedExtension($callback, $parameters)
        {
            [$class, $method] = \Illuminate\Support\Str::parseCallback($callback, 'validate');
            return $this->container->make($class)->{$method}(...\array_values($parameters));
        }
        /**
         * Encode the attribute with the placeholder hash.
         *
         * @return string
         */
        protected static function encodeAttributeWithPlaceholder(string $attribute)
        {
            return \str_replace('\.', '__dot__' . static::$placeholderHash, $attribute);
        }
        /**
         * Decode an attribute with a placeholder hash.
         *
         * @return string
         */
        protected static function decodeAttributeWithPlaceholder(string $attribute)
        {
            return \str_replace('__dot__' . static::$placeholderHash, '\.', $attribute);
        }
        /**
         * Fake the DNS lookups performed by validation rules so they always succeed.
         *
         * @param  bool  $value
         * @return void
         */
        public static function fakeDnsLookups($value = true)
        {
            static::$fakeDnsLookups = $value;
        }
        /**
         * Flush the validator's global state.
         *
         * @return void
         */
        public static function flushState()
        {
            static::$placeholderHash = null;
            static::$fakeDnsLookups = false;
        }
        /**
         * Handle dynamic calls to class methods.
         *
         * @param  string  $method
         * @param  array  $parameters
         * @return mixed
         *
         * @throws \BadMethodCallException
         */
        public function __call($method, $parameters)
        {
            $rule = \Illuminate\Support\Str::snake(\substr($method, 8));
            if (isset($this->extensions[$rule])) {
                return $this->callExtension($rule, $parameters);
            }
            throw new \BadMethodCallException(\sprintf('Method %s::%s does not exist.', static::class, $method));
        }
        private function __elide_builtinSuccess()
        {
            if (\get_class($this) !== self::class || isset($this->messages) || $this->extensions !== [] || $this->excludeAttributes !== [] || $this->ensureExponentWithinAllowedRangeUsing !== null || $this->rules === [] || $this->defaultNumericRules !== ['Numeric', 'Integer', 'Decimal'] || $this->numericRules !== $this->defaultNumericRules || $this->dependentRules !== array(0 => 'After', 1 => 'AfterOrEqual', 2 => 'Before', 3 => 'BeforeOrEqual', 4 => 'Confirmed', 5 => 'Different', 6 => 'ExcludeIf', 7 => 'ExcludeUnless', 8 => 'ExcludeWith', 9 => 'ExcludeWithout', 10 => 'Gt', 11 => 'Gte', 12 => 'Lt', 13 => 'Lte', 14 => 'AcceptedIf', 15 => 'DeclinedIf', 16 => 'RequiredIf', 17 => 'RequiredIfAccepted', 18 => 'RequiredIfDeclined', 19 => 'RequiredUnless', 20 => 'RequiredWith', 21 => 'RequiredWithAll', 22 => 'RequiredWithout', 23 => 'RequiredWithoutAll', 24 => 'PresentIf', 25 => 'PresentUnless', 26 => 'PresentWith', 27 => 'PresentWithAll', 28 => 'Prohibited', 29 => 'ProhibitedIf', 30 => 'ProhibitedIfAccepted', 31 => 'ProhibitedIfDeclined', 32 => 'ProhibitedUnless', 33 => 'Prohibits', 34 => 'MissingIf', 35 => 'MissingUnless', 36 => 'MissingWith', 37 => 'MissingWithAll', 38 => 'Same', 39 => 'Unique')) {
                return false;
            }
            static $__elide_sdk;
            if (!(\class_exists('Illuminate\Support\MessageBag', false) && \class_exists('Illuminate\Support\Str', false) && \class_exists('Illuminate\Support\Arr', false) && \class_exists('Illuminate\Validation\ValidationRuleParser', false)) || !$__elide_sdk ??= \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\MessageBag', array('Countable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\Jsonable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Jsonable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Support\MessageBag' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/MessageBag.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Countable', 1 => 'Illuminate\Contracts\Support\Arrayable'), 'instantiable' => false), 'Illuminate\Contracts\Support\MessageProvider' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/MessageProvider.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\MessageBag' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/MessageBag.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Countable', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Support\Jsonable', 3 => 'Illuminate\Contracts\Support\MessageBag', 4 => 'Illuminate\Contracts\Support\MessageProvider', 5 => 'JsonSerializable', 6 => 'Stringable'), 'instantiable' => true), 'JsonSerializable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Str', array('Illuminate\Support\Str' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Str.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Support\Arr', array('Illuminate\Support\Arr' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Collections/Arr.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(), 'instantiable' => true), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false))) && \Elide\Runtime\DefinitionPlan::accepts('Illuminate\Validation\ValidationRuleParser', array('Illuminate\Validation\ValidationRuleParser' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidationRuleParser.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => true)))) {
                return false;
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
        private function __elide_plainWildcardAttribute(string $attribute)
        {
            if (\strlen($attribute) > 128) {
                return false;
            }
            $segments = \explode('.', $attribute);
            if (\count($segments) > 16) {
                return false;
            }
            foreach ($segments as $segment) {
                if ($segment !== '*' && ($segment === '' || \strspn($segment, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-') !== \strlen($segment))) {
                    return false;
                }
            }
            return true;
        }
        private function __elide_plainWildcardData(array $data, int $depth = 0)
        {
            if ($depth >= 64) {
                return false;
            }
            foreach ($data as $key => $value) {
                // Native null initialization can write through even deeply shared refs.
                if ($key === '' || \strlen((string) $key) > 128 || \ReflectionReference::fromArrayElement($data, $key) !== null || \strpbrk((string) $key, '.*') !== false) {
                    return false;
                }
                if (\is_array($value)) {
                    if (!$this->__elide_plainWildcardData($value, $depth + 1)) {
                        return false;
                    }
                } elseif (!\is_scalar($value) && $value !== null) {
                    return false;
                }
            }
            return true;
        }
        private function __elide_wildcardKeys($data, array $segments, int $offset, string $prefix, array &$keys)
        {
            if ($offset === \count($segments)) {
                if (\is_array($data)) {
                    return false;
                }
                if (\strlen($prefix) > 256 || \is_int(\array_key_first([$prefix => true]))) {
                    return false;
                }
                $keys[] = $prefix;
                return true;
            }
            if (!\is_array($data)) {
                return false;
            }
            $segment = $segments[$offset];
            if ($segment === '*') {
                foreach ($data as $key => $value) {
                    if (!$this->__elide_wildcardKeys($value, $segments, $offset + 1, $prefix === '' ? (string) $key : $prefix . '.' . $key, $keys)) {
                        return false;
                    }
                }
                return true;
            }
            if (!\array_key_exists($segment, $data)) {
                return false;
            }
            return $this->__elide_wildcardKeys($data[$segment], $segments, $offset + 1, $prefix === '' ? $segment : $prefix . '.' . $segment, $keys);
        }
        private function __elide_parseData(array $data, array $replacements)
        {
            $result = [];
            foreach ($data as $key => $value) {
                if (\is_array($value)) {
                    $value = $this->__elide_parseData($value, $replacements);
                }
                if (\is_string($key) && \strpbrk($key, '.*') !== false) {
                    $key = \str_replace(['.', '*'], $replacements, $key);
                }
                $result[$key] = $value;
            }
            return $result;
        }
        private function __elide_replacePlaceholders(array $data, array $needles)
        {
            $result = [];
            foreach ($data as $key => $value) {
                // Even an empty hash leaves seven bytes in "__dot__". Integer keys
                // and shorter strings cannot contain either placeholder.
                $result[isset($key[6]) && \strpos($key, '_') !== false ? \str_replace($needles, ['.', '*'], (string) $key) : $key] = \is_array($value) ? $this->__elide_replacePlaceholders($value, $needles) : $value;
            }
            return $result;
        }
    }
}
