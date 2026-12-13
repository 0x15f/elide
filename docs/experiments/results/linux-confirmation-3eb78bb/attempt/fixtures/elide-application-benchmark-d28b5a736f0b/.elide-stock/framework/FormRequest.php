<?php

namespace Illuminate\Foundation\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Contracts\Validation\ValidatesWhenResolved;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\Attributes\ErrorBag;
use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\Attributes\RedirectTo;
use Illuminate\Foundation\Http\Attributes\RedirectToRoute;
use Illuminate\Foundation\Http\Attributes\StopOnFirstFailure;
use Illuminate\Foundation\Http\Concerns\InteractsWithModels;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidatesWhenResolvedTrait;
use ReflectionClass;
class FormRequest extends \Illuminate\Http\Request implements \Illuminate\Contracts\Validation\ValidatesWhenResolved
{
    use \Illuminate\Foundation\Http\Concerns\InteractsWithModels, \Illuminate\Validation\ValidatesWhenResolvedTrait;
    /**
     * The container instance.
     *
     * @var \Illuminate\Contracts\Container\Container
     */
    protected $container;
    /**
     * The redirector instance.
     *
     * @var \Illuminate\Routing\Redirector
     */
    protected $redirector;
    /**
     * The URI to redirect to if validation fails.
     *
     * @var string
     */
    protected $redirect;
    /**
     * The route to redirect to if validation fails.
     *
     * @var string
     */
    protected $redirectRoute;
    /**
     * The controller action to redirect to if validation fails.
     *
     * @var string
     */
    protected $redirectAction;
    /**
     * The key to be used for the view error bag.
     *
     * @var string
     */
    protected $errorBag = 'default';
    /**
     * Indicates whether validation should stop after the first rule failure.
     *
     * @var bool
     */
    protected $stopOnFirstFailure = false;
    /**
     * The validator instance.
     *
     * @var \Illuminate\Contracts\Validation\Validator
     */
    protected $validator;
    /**
     * Indicates if unknown fields should be rejected for all form requests.
     */
    protected static bool $globalFailOnUnknownFields = false;
    /**
     * Get the validator instance for the request.
     *
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function getValidatorInstance()
    {
        if ($this->validator) {
            return $this->validator;
        }
        $this->configureFromAttributes();
        $factory = $this->container->make(\Illuminate\Contracts\Validation\Factory::class);
        if (method_exists($this, 'validator')) {
            $validator = $this->container->call($this->validator(...), ['factory' => $factory]);
        } else {
            $validator = $this->createDefaultValidator($factory);
        }
        if (method_exists($this, 'withValidator')) {
            $this->withValidator($validator);
        }
        if (method_exists($this, 'after')) {
            $validator->after($this->container->call($this->after(...), ['validator' => $validator]));
        }
        if ($this->shouldFailOnUnknownFields()) {
            $validator->after(function (\Illuminate\Contracts\Validation\Validator $validator) {
                $this->validateNoUnknownFields($validator);
            });
        }
        $this->setValidator($validator);
        return $this->validator;
    }
    /**
     * Configure the form request from class attributes.
     *
     * @return void
     */
    protected function configureFromAttributes()
    {
        if ($this->nearestClassWithAttribute([\Illuminate\Foundation\Http\Attributes\StopOnFirstFailure::class], ['stopOnFirstFailure'])) {
            $this->stopOnFirstFailure = true;
        }
        $reflection = $this->nearestClassWithAttribute([\Illuminate\Foundation\Http\Attributes\RedirectTo::class, \Illuminate\Foundation\Http\Attributes\RedirectToRoute::class], ['redirect', 'redirectRoute', 'redirectAction']);
        if ($reflection) {
            $redirectTo = $reflection->getAttributes(\Illuminate\Foundation\Http\Attributes\RedirectTo::class);
            if ($redirectTo !== []) {
                $this->redirect = $redirectTo[0]->newInstance()->url;
            }
            $redirectToRoute = $reflection->getAttributes(\Illuminate\Foundation\Http\Attributes\RedirectToRoute::class);
            if ($redirectToRoute !== []) {
                $this->redirectRoute = $redirectToRoute[0]->newInstance()->route;
            }
        }
        if ($reflection = $this->nearestClassWithAttribute([\Illuminate\Foundation\Http\Attributes\ErrorBag::class], ['errorBag'])) {
            $this->errorBag = $reflection->getAttributes(\Illuminate\Foundation\Http\Attributes\ErrorBag::class)[0]->newInstance()->name;
        }
    }
    /**
     * Create the default validator instance.
     *
     * @param  \Illuminate\Contracts\Validation\Factory  $factory
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function createDefaultValidator(\Illuminate\Contracts\Validation\Factory $factory)
    {
        $rules = $this->validationRules();
        $validator = $factory->make($this->validationData(), $rules, $this->messages(), $this->attributes())->stopOnFirstFailure($this->stopOnFirstFailure);
        if ($this->isPrecognitive()) {
            $validator->setRules($this->filterPrecognitiveRules($validator->getRulesWithoutPlaceholders()));
        }
        return $validator;
    }
    /**
     * Get data to be validated from the request.
     *
     * @return array
     */
    public function validationData()
    {
        return $this->all();
    }
    /**
     * Get the validation rules for this form request.
     *
     * @return array
     */
    protected function validationRules()
    {
        return method_exists($this, 'rules') ? $this->container->call([$this, 'rules']) : [];
    }
    /**
     * Determine if fields not present in rules should fail validation.
     */
    protected function shouldFailOnUnknownFields(): bool
    {
        $reflection = $this->nearestClassWithAttribute([\Illuminate\Foundation\Http\Attributes\FailOnUnknownFields::class]);
        return $reflection ? $reflection->getAttributes(\Illuminate\Foundation\Http\Attributes\FailOnUnknownFields::class)[0]->newInstance()->value : static::$globalFailOnUnknownFields;
    }
    /**
     * Validate that no unknown fields were sent as input.
     */
    protected function validateNoUnknownFields(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $allowedKeys = array_keys($this->validationRules());
        $input = $this->isJson() ? $this->json()->all() : $this->request->all();
        $input = \Illuminate\Support\Arr::except($input, ['_token', '_method']);
        foreach ($this->dotInputKeys($input) as $inputKey) {
            if (!$this->isKnownField($inputKey, $allowedKeys)) {
                $inputKey = str_replace('\.', '.', $inputKey);
                $validator->errors()->add($inputKey, trans('validation.prohibited', ['attribute' => str_replace('_', ' ', $inputKey)]));
            }
        }
    }
    /**
     * Flatten the given input's keys into dot notation, escaping literal dots within keys.
     */
    protected function dotInputKeys(array $input, string $prefix = ''): array
    {
        $keys = [];
        foreach ($input as $key => $value) {
            $key = $prefix . str_replace('.', '\.', (string) $key);
            if (is_array($value) && $value !== []) {
                $keys = array_merge($keys, $this->dotInputKeys($value, $key . '.'));
            } else {
                $keys[] = $key;
            }
        }
        return $keys;
    }
    /**
     * Determine if the given input key is an allowed key based on the validation rules.
     */
    protected function isKnownField(string $inputKey, array $allowedKeys): bool
    {
        foreach ($allowedKeys as $ruleKey) {
            if ($ruleKey === $inputKey) {
                return true;
            }
            if (str_ends_with($inputKey, '_confirmation') && $ruleKey === substr($inputKey, 0, -13)) {
                return true;
            }
            if (str_contains($ruleKey, '*')) {
                $pattern = '/^' . str_replace('\*', '(?:[^.\\\\]|\\\\.)+', preg_quote($ruleKey, '/')) . '$/';
                if (preg_match($pattern, $inputKey)) {
                    return true;
                }
            }
        }
        return false;
    }
    /**
     * Handle a failed validation attempt.
     *
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        $exception = $validator->getException();
        throw (new $exception($validator))->errorBag($this->errorBag)->redirectTo($this->getRedirectUrl());
    }
    /**
     * Get the URL to redirect to on a validation error.
     *
     * @return string
     */
    protected function getRedirectUrl()
    {
        $url = $this->redirector->getUrlGenerator();
        return match (true) {
            !empty($this->redirect) => $url->to($this->redirect),
            !empty($this->redirectRoute) => $url->route($this->redirectRoute),
            !empty($this->redirectAction) => $url->action($this->redirectAction),
            default => $url->previous(),
        };
    }
    /**
     * Determine if the request passes the authorization check.
     *
     * @return bool
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     */
    protected function passesAuthorization()
    {
        if (method_exists($this, 'authorize')) {
            $result = $this->container->call([$this, 'authorize']);
            return $result instanceof \Illuminate\Auth\Access\Response ? $result->authorize() : $result;
        }
        return true;
    }
    /**
     * Handle a failed authorization attempt.
     *
     * @return void
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     */
    protected function failedAuthorization()
    {
        throw new \Illuminate\Auth\Access\AuthorizationException();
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
        return is_array($keys) ? $this->validator->safe()->only($keys) : $this->validator->safe();
    }
    /**
     * Get the validated data from the request.
     *
     * @param  array|int|string|null  $key
     * @param  mixed  $default
     * @return mixed
     */
    public function validated($key = null, $default = null)
    {
        return data_get($this->validator->validated(), $key, $default);
    }
    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages()
    {
        return [];
    }
    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes()
    {
        return [];
    }
    /**
     * Get the nearest class in the request's hierarchy that applies any of the given attributes.
     *
     * @param  array<int, class-string>  $attributes
     * @param  array<int, string>  $properties
     * @return \ReflectionClass<\Illuminate\Foundation\Http\FormRequest>|null
     */
    protected function nearestClassWithAttribute(array $attributes, array $properties = [])
    {
        static $__elide_identity = [];
        $__elide_class = \get_class($this);
        switch ($__elide_class) {
            case 'ApplicationBenchmark\Input':
                if (!$__elide_identity[$__elide_class] ??= \Elide\Runtime\DefinitionPlan::accepts($__elide_class, array('ApplicationBenchmark\Input' => array('project' => 'app/Workload.php', 'parent' => 'Illuminate\Foundation\Http\FormRequest', 'traits' => array(), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Validation\ValidatesWhenResolved', 3 => 'Stringable'), 'instantiable' => true), 'ArrayAccess' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Illuminate\Contracts\Support\Arrayable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Support/Arrayable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Contracts\Validation\ValidatesWhenResolved' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Contracts/Validation/ValidatesWhenResolved.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Foundation\Http\Concerns\InteractsWithModels' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/Concerns/InteractsWithModels.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Foundation\Http\FormRequest' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Foundation/Http/FormRequest.php', 'parent' => 'Illuminate\Http\Request', 'traits' => array(0 => 'Illuminate\Foundation\Http\Concerns\InteractsWithModels', 1 => 'Illuminate\Validation\ValidatesWhenResolvedTrait'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Illuminate\Contracts\Validation\ValidatesWhenResolved', 3 => 'Stringable'), 'instantiable' => true), 'Illuminate\Http\Concerns\CanBePrecognitive' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/CanBePrecognitive.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithContentTypes' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithContentTypes.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithFlashData' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithFlashData.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Concerns\InteractsWithInput' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Concerns/InteractsWithInput.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Support\Traits\Dumpable', 1 => 'Illuminate\Support\Traits\InteractsWithData'), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Http\Request' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Http/Request.php', 'parent' => 'Symfony\Component\HttpFoundation\Request', 'traits' => array(0 => 'Illuminate\Http\Concerns\CanBePrecognitive', 1 => 'Illuminate\Http\Concerns\InteractsWithContentTypes', 2 => 'Illuminate\Http\Concerns\InteractsWithFlashData', 3 => 'Illuminate\Http\Concerns\InteractsWithInput', 4 => 'Illuminate\Support\Traits\Conditionable', 5 => 'Illuminate\Support\Traits\Macroable'), 'interfaces' => array(0 => 'ArrayAccess', 1 => 'Illuminate\Contracts\Support\Arrayable', 2 => 'Stringable'), 'instantiable' => true), 'Illuminate\Support\Traits\Conditionable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Conditionable/Traits/Conditionable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Dumpable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/Dumpable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\InteractsWithData' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Support/Traits/InteractsWithData.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Support\Traits\Macroable' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Macroable/Traits/Macroable.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Validation\ValidatesWhenResolvedTrait' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Validation/ValidatesWhenResolvedTrait.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Stringable' => array('internal' => true, 'interface' => true, 'trait' => false, 'enum' => false, 'instantiable' => false, 'parent' => NULL, 'interfaces' => array()), 'Symfony\Component\HttpFoundation\Request' => array('external' => '/home/runner/work/_temp/elide-confirmation-49069856423-1/preparation/frozen/vendor/symfony/http-foundation/Request.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(0 => 'Stringable'), 'instantiable' => true)))) {
                    break;
                }
                if ($attributes === array(0 => 'Illuminate\Foundation\Http\Attributes\StopOnFirstFailure') && $properties === array(0 => 'stopOnFirstFailure')) {
                    return null;
                }
                if ($attributes === array(0 => 'Illuminate\Foundation\Http\Attributes\RedirectTo', 1 => 'Illuminate\Foundation\Http\Attributes\RedirectToRoute') && $properties === array(0 => 'redirect', 1 => 'redirectRoute', 2 => 'redirectAction')) {
                    return null;
                }
                if ($attributes === array(0 => 'Illuminate\Foundation\Http\Attributes\ErrorBag') && $properties === array(0 => 'errorBag')) {
                    return null;
                }
                if ($attributes === array(0 => 'Illuminate\Foundation\Http\Attributes\FailOnUnknownFields') && $properties === array()) {
                    return null;
                }
                break;
        }
        $reflection = new \ReflectionClass($this);
        do {
            foreach ($attributes as $attribute) {
                if ($reflection->getAttributes($attribute) !== []) {
                    return $reflection;
                }
            }
            foreach ($properties as $property) {
                if ($reflection->hasProperty($property) && $reflection->getProperty($property)->class === $reflection->name) {
                    return null;
                }
            }
        } while (($reflection = $reflection->getParentClass()) && $reflection->name !== self::class);
        return null;
    }
    /**
     * Enable or disable unknown-field rejection globally for all form requests.
     */
    public static function failOnUnknownFields(bool $value = true): void
    {
        static::$globalFailOnUnknownFields = $value;
    }
    /**
     * Set the Validator instance.
     *
     * @return $this
     */
    public function setValidator(\Illuminate\Contracts\Validation\Validator $validator)
    {
        $this->validator = $validator;
        return $this;
    }
    /**
     * Set the Redirector instance.
     *
     * @return $this
     */
    public function setRedirector(\Illuminate\Routing\Redirector $redirector)
    {
        $this->redirector = $redirector;
        return $this;
    }
    /**
     * Set the container implementation.
     *
     * @return $this
     */
    public function setContainer(\Illuminate\Contracts\Container\Container $container)
    {
        $this->container = $container;
        return $this;
    }
    /**
     * Flush the global state of the form request.
     */
    public static function flushState(): void
    {
        static::$globalFailOnUnknownFields = false;
    }
}
