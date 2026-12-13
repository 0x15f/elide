<?php

namespace Illuminate\Routing;

use Illuminate\Container\Container;
use Illuminate\Routing\Contracts\ControllerDispatcher as ControllerDispatcherContract;
use Illuminate\Support\Collection;
if (\Elide\Runtime\FrameworkOverlay::prepare('Illuminate\Routing\ControllerDispatcher', array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/ControllerDispatcher.php'), array(0 => 'Illuminate\Routing\FiltersControllerMiddleware', 1 => 'Illuminate\Routing\ResolvesRouteDependencies'), array('Illuminate\Routing\Contracts\ControllerDispatcher' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Contracts/ControllerDispatcher.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Routing\ControllerDispatcher' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/ControllerDispatcher.php', 'parent' => NULL, 'traits' => array(0 => 'Illuminate\Routing\FiltersControllerMiddleware', 1 => 'Illuminate\Routing\ResolvesRouteDependencies'), 'interfaces' => array(0 => 'Illuminate\Routing\Contracts\ControllerDispatcher'), 'instantiable' => true), 'Illuminate\Routing\FiltersControllerMiddleware' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/FiltersControllerMiddleware.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false), 'Illuminate\Routing\ResolvesRouteDependencies' => array('external' => '/home/runner/work/_temp/elide-confirmation-49055824526-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/ResolvesRouteDependencies.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false)), array(0 => 'Illuminate\Routing\Contracts\ControllerDispatcher'))) {
    class ControllerDispatcher implements \Illuminate\Routing\Contracts\ControllerDispatcher
    {
        use \Illuminate\Routing\FiltersControllerMiddleware, \Illuminate\Routing\ResolvesRouteDependencies;
        /**
         * The container instance.
         *
         * @var \Illuminate\Container\Container
         */
        protected $container;
        /**
         * Create a new controller dispatcher instance.
         */
        public function __construct(\Illuminate\Container\Container $container)
        {
            $this->container = $container;
        }
        /**
         * Dispatch a request to a given controller and method.
         *
         * @param  mixed  $controller
         * @param  string  $method
         * @return mixed
         */
        public function dispatch(\Illuminate\Routing\Route $route, $controller, $method)
        {
            $parameters = $this->resolveParameters($route, $controller, $method);
            if (\method_exists($controller, 'callAction')) {
                return $controller->callAction($method, $parameters);
            }
            return match ($method) {
                '__invoke' => $controller->__invoke(...\array_values($parameters)),
                'accepts' => $controller->accepts(...\array_values($parameters)),
                'acceptsAnyContentType' => $controller->acceptsAnyContentType(...\array_values($parameters)),
                'acceptsHtml' => $controller->acceptsHtml(...\array_values($parameters)),
                'acceptsJson' => $controller->acceptsJson(...\array_values($parameters)),
                'acceptsMarkdown' => $controller->acceptsMarkdown(...\array_values($parameters)),
                'ajax' => $controller->ajax(...\array_values($parameters)),
                'all' => $controller->all(...\array_values($parameters)),
                'allFiles' => $controller->allFiles(...\array_values($parameters)),
                'anyFilled' => $controller->anyFilled(...\array_values($parameters)),
                'array' => $controller->array(...\array_values($parameters)),
                'attributes' => $controller->attributes(...\array_values($parameters)),
                'authorize' => $controller->authorize(...\array_values($parameters)),
                'bearerToken' => $controller->bearerToken(...\array_values($parameters)),
                'boolean' => $controller->boolean(...\array_values($parameters)),
                'callAction' => $controller->callAction(...\array_values($parameters)),
                'capture' => $controller->capture(...\array_values($parameters)),
                'clamp' => $controller->clamp(...\array_values($parameters)),
                'collect' => $controller->collect(...\array_values($parameters)),
                'cookie' => $controller->cookie(...\array_values($parameters)),
                'create' => $controller->create(...\array_values($parameters)),
                'createFrom' => $controller->createFrom(...\array_values($parameters)),
                'createFromBase' => $controller->createFromBase(...\array_values($parameters)),
                'createFromGlobals' => $controller->createFromGlobals(...\array_values($parameters)),
                'date' => $controller->date(...\array_values($parameters)),
                'dd' => $controller->dd(...\array_values($parameters)),
                'decodedPath' => $controller->decodedPath(...\array_values($parameters)),
                'dump' => $controller->dump(...\array_values($parameters)),
                'duplicate' => $controller->duplicate(...\array_values($parameters)),
                'enableHttpMethodParameterOverride' => $controller->enableHttpMethodParameterOverride(...\array_values($parameters)),
                'enum' => $controller->enum(...\array_values($parameters)),
                'enums' => $controller->enums(...\array_values($parameters)),
                'except' => $controller->except(...\array_values($parameters)),
                'exists' => $controller->exists(...\array_values($parameters)),
                'expectsJson' => $controller->expectsJson(...\array_values($parameters)),
                'failOnUnknownFields' => $controller->failOnUnknownFields(...\array_values($parameters)),
                'file' => $controller->file(...\array_values($parameters)),
                'filled' => $controller->filled(...\array_values($parameters)),
                'filterPrecognitiveRules' => $controller->filterPrecognitiveRules(...\array_values($parameters)),
                'fingerprint' => $controller->fingerprint(...\array_values($parameters)),
                'flash' => $controller->flash(...\array_values($parameters)),
                'flashExcept' => $controller->flashExcept(...\array_values($parameters)),
                'flashOnly' => $controller->flashOnly(...\array_values($parameters)),
                'float' => $controller->float(...\array_values($parameters)),
                'fluent' => $controller->fluent(...\array_values($parameters)),
                'flush' => $controller->flush(...\array_values($parameters)),
                'flushMacros' => $controller->flushMacros(...\array_values($parameters)),
                'flushState' => $controller->flushState(...\array_values($parameters)),
                'format' => $controller->format(...\array_values($parameters)),
                'fullUrl' => $controller->fullUrl(...\array_values($parameters)),
                'fullUrlIs' => $controller->fullUrlIs(...\array_values($parameters)),
                'fullUrlWithQuery' => $controller->fullUrlWithQuery(...\array_values($parameters)),
                'fullUrlWithoutQuery' => $controller->fullUrlWithoutQuery(...\array_values($parameters)),
                'get' => $controller->get(...\array_values($parameters)),
                'getAcceptableContentTypes' => $controller->getAcceptableContentTypes(...\array_values($parameters)),
                'getAllowedHttpMethodOverride' => $controller->getAllowedHttpMethodOverride(...\array_values($parameters)),
                'getBasePath' => $controller->getBasePath(...\array_values($parameters)),
                'getBaseUrl' => $controller->getBaseUrl(...\array_values($parameters)),
                'getCharsets' => $controller->getCharsets(...\array_values($parameters)),
                'getClientIp' => $controller->getClientIp(...\array_values($parameters)),
                'getClientIps' => $controller->getClientIps(...\array_values($parameters)),
                'getContent' => $controller->getContent(...\array_values($parameters)),
                'getContentTypeFormat' => $controller->getContentTypeFormat(...\array_values($parameters)),
                'getDefaultLocale' => $controller->getDefaultLocale(...\array_values($parameters)),
                'getETags' => $controller->getETags(...\array_values($parameters)),
                'getEncodings' => $controller->getEncodings(...\array_values($parameters)),
                'getFormat' => $controller->getFormat(...\array_values($parameters)),
                'getHost' => $controller->getHost(...\array_values($parameters)),
                'getHttpHost' => $controller->getHttpHost(...\array_values($parameters)),
                'getHttpMethodParameterOverride' => $controller->getHttpMethodParameterOverride(...\array_values($parameters)),
                'getLanguages' => $controller->getLanguages(...\array_values($parameters)),
                'getLocale' => $controller->getLocale(...\array_values($parameters)),
                'getMethod' => $controller->getMethod(...\array_values($parameters)),
                'getMiddleware' => $controller->getMiddleware(...\array_values($parameters)),
                'getMimeType' => $controller->getMimeType(...\array_values($parameters)),
                'getMimeTypes' => $controller->getMimeTypes(...\array_values($parameters)),
                'getPassword' => $controller->getPassword(...\array_values($parameters)),
                'getPathInfo' => $controller->getPathInfo(...\array_values($parameters)),
                'getPayload' => $controller->getPayload(...\array_values($parameters)),
                'getPort' => $controller->getPort(...\array_values($parameters)),
                'getPreferredFormat' => $controller->getPreferredFormat(...\array_values($parameters)),
                'getPreferredLanguage' => $controller->getPreferredLanguage(...\array_values($parameters)),
                'getProtocolVersion' => $controller->getProtocolVersion(...\array_values($parameters)),
                'getQueryString' => $controller->getQueryString(...\array_values($parameters)),
                'getRealMethod' => $controller->getRealMethod(...\array_values($parameters)),
                'getRelativeUriForPath' => $controller->getRelativeUriForPath(...\array_values($parameters)),
                'getRequestFormat' => $controller->getRequestFormat(...\array_values($parameters)),
                'getRequestUri' => $controller->getRequestUri(...\array_values($parameters)),
                'getRouteResolver' => $controller->getRouteResolver(...\array_values($parameters)),
                'getScheme' => $controller->getScheme(...\array_values($parameters)),
                'getSchemeAndHttpHost' => $controller->getSchemeAndHttpHost(...\array_values($parameters)),
                'getScriptName' => $controller->getScriptName(...\array_values($parameters)),
                'getSession' => $controller->getSession(...\array_values($parameters)),
                'getStructuredSuffixFormat' => $controller->getStructuredSuffixFormat(...\array_values($parameters)),
                'getTrustedHeaderSet' => $controller->getTrustedHeaderSet(...\array_values($parameters)),
                'getTrustedHosts' => $controller->getTrustedHosts(...\array_values($parameters)),
                'getTrustedProxies' => $controller->getTrustedProxies(...\array_values($parameters)),
                'getUri' => $controller->getUri(...\array_values($parameters)),
                'getUriForPath' => $controller->getUriForPath(...\array_values($parameters)),
                'getUser' => $controller->getUser(...\array_values($parameters)),
                'getUserInfo' => $controller->getUserInfo(...\array_values($parameters)),
                'getUserResolver' => $controller->getUserResolver(...\array_values($parameters)),
                'handle' => $controller->handle(...\array_values($parameters)),
                'has' => $controller->has(...\array_values($parameters)),
                'hasAny' => $controller->hasAny(...\array_values($parameters)),
                'hasCookie' => $controller->hasCookie(...\array_values($parameters)),
                'hasFile' => $controller->hasFile(...\array_values($parameters)),
                'hasHeader' => $controller->hasHeader(...\array_values($parameters)),
                'hasMacro' => $controller->hasMacro(...\array_values($parameters)),
                'hasPreviousSession' => $controller->hasPreviousSession(...\array_values($parameters)),
                'hasSession' => $controller->hasSession(...\array_values($parameters)),
                'header' => $controller->header(...\array_values($parameters)),
                'host' => $controller->host(...\array_values($parameters)),
                'httpHost' => $controller->httpHost(...\array_values($parameters)),
                'image' => $controller->image(...\array_values($parameters)),
                'initialize' => $controller->initialize(...\array_values($parameters)),
                'input' => $controller->input(...\array_values($parameters)),
                'instance' => $controller->instance(...\array_values($parameters)),
                'integer' => $controller->integer(...\array_values($parameters)),
                'interval' => $controller->interval(...\array_values($parameters)),
                'ip' => $controller->ip(...\array_values($parameters)),
                'ips' => $controller->ips(...\array_values($parameters)),
                'is' => $controller->is(...\array_values($parameters)),
                'isAttemptingPrecognition' => $controller->isAttemptingPrecognition(...\array_values($parameters)),
                'isFromTrustedProxy' => $controller->isFromTrustedProxy(...\array_values($parameters)),
                'isJson' => $controller->isJson(...\array_values($parameters)),
                'isMethod' => $controller->isMethod(...\array_values($parameters)),
                'isMethodCacheable' => $controller->isMethodCacheable(...\array_values($parameters)),
                'isMethodIdempotent' => $controller->isMethodIdempotent(...\array_values($parameters)),
                'isMethodSafe' => $controller->isMethodSafe(...\array_values($parameters)),
                'isNoCache' => $controller->isNoCache(...\array_values($parameters)),
                'isNotFilled' => $controller->isNotFilled(...\array_values($parameters)),
                'isPrecognitive' => $controller->isPrecognitive(...\array_values($parameters)),
                'isSecure' => $controller->isSecure(...\array_values($parameters)),
                'isXmlHttpRequest' => $controller->isXmlHttpRequest(...\array_values($parameters)),
                'json' => $controller->json(...\array_values($parameters)),
                'keys' => $controller->keys(...\array_values($parameters)),
                'macro' => $controller->macro(...\array_values($parameters)),
                'matchesType' => $controller->matchesType(...\array_values($parameters)),
                'merge' => $controller->merge(...\array_values($parameters)),
                'mergeIfMissing' => $controller->mergeIfMissing(...\array_values($parameters)),
                'messages' => $controller->messages(...\array_values($parameters)),
                'method' => $controller->method(...\array_values($parameters)),
                'middleware' => $controller->middleware(...\array_values($parameters)),
                'missing' => $controller->missing(...\array_values($parameters)),
                'mixin' => $controller->mixin(...\array_values($parameters)),
                'model' => $controller->model(...\array_values($parameters)),
                'modelOrFail' => $controller->modelOrFail(...\array_values($parameters)),
                'models' => $controller->models(...\array_values($parameters)),
                'normalizeQueryString' => $controller->normalizeQueryString(...\array_values($parameters)),
                'offsetExists' => $controller->offsetExists(...\array_values($parameters)),
                'offsetGet' => $controller->offsetGet(...\array_values($parameters)),
                'offsetSet' => $controller->offsetSet(...\array_values($parameters)),
                'offsetUnset' => $controller->offsetUnset(...\array_values($parameters)),
                'old' => $controller->old(...\array_values($parameters)),
                'only' => $controller->only(...\array_values($parameters)),
                'overrideGlobals' => $controller->overrideGlobals(...\array_values($parameters)),
                'path' => $controller->path(...\array_values($parameters)),
                'pjax' => $controller->pjax(...\array_values($parameters)),
                'post' => $controller->post(...\array_values($parameters)),
                'preferSafeContent' => $controller->preferSafeContent(...\array_values($parameters)),
                'prefers' => $controller->prefers(...\array_values($parameters)),
                'prefetch' => $controller->prefetch(...\array_values($parameters)),
                'query' => $controller->query(...\array_values($parameters)),
                'replace' => $controller->replace(...\array_values($parameters)),
                'root' => $controller->root(...\array_values($parameters)),
                'route' => $controller->route(...\array_values($parameters)),
                'routeIs' => $controller->routeIs(...\array_values($parameters)),
                'rules' => $controller->rules(...\array_values($parameters)),
                'safe' => $controller->safe(...\array_values($parameters)),
                'schemeAndHttpHost' => $controller->schemeAndHttpHost(...\array_values($parameters)),
                'secure' => $controller->secure(...\array_values($parameters)),
                'segment' => $controller->segment(...\array_values($parameters)),
                'segments' => $controller->segments(...\array_values($parameters)),
                'server' => $controller->server(...\array_values($parameters)),
                'session' => $controller->session(...\array_values($parameters)),
                'setAllowedHttpMethodOverride' => $controller->setAllowedHttpMethodOverride(...\array_values($parameters)),
                'setContainer' => $controller->setContainer(...\array_values($parameters)),
                'setDefaultLocale' => $controller->setDefaultLocale(...\array_values($parameters)),
                'setDefaultRequestLocale' => $controller->setDefaultRequestLocale(...\array_values($parameters)),
                'setFactory' => $controller->setFactory(...\array_values($parameters)),
                'setFormat' => $controller->setFormat(...\array_values($parameters)),
                'setJson' => $controller->setJson(...\array_values($parameters)),
                'setLaravelSession' => $controller->setLaravelSession(...\array_values($parameters)),
                'setLocale' => $controller->setLocale(...\array_values($parameters)),
                'setMethod' => $controller->setMethod(...\array_values($parameters)),
                'setRedirector' => $controller->setRedirector(...\array_values($parameters)),
                'setRequestFormat' => $controller->setRequestFormat(...\array_values($parameters)),
                'setRequestLocale' => $controller->setRequestLocale(...\array_values($parameters)),
                'setRouteResolver' => $controller->setRouteResolver(...\array_values($parameters)),
                'setSession' => $controller->setSession(...\array_values($parameters)),
                'setSessionFactory' => $controller->setSessionFactory(...\array_values($parameters)),
                'setTrustedHosts' => $controller->setTrustedHosts(...\array_values($parameters)),
                'setTrustedProxies' => $controller->setTrustedProxies(...\array_values($parameters)),
                'setUserResolver' => $controller->setUserResolver(...\array_values($parameters)),
                'setValidator' => $controller->setValidator(...\array_values($parameters)),
                'str' => $controller->str(...\array_values($parameters)),
                'string' => $controller->string(...\array_values($parameters)),
                'toArray' => $controller->toArray(...\array_values($parameters)),
                'ulid' => $controller->ulid(...\array_values($parameters)),
                'unless' => $controller->unless(...\array_values($parameters)),
                'uri' => $controller->uri(...\array_values($parameters)),
                'url' => $controller->url(...\array_values($parameters)),
                'user' => $controller->user(...\array_values($parameters)),
                'userAgent' => $controller->userAgent(...\array_values($parameters)),
                'uuid' => $controller->uuid(...\array_values($parameters)),
                'validateResolved' => $controller->validateResolved(...\array_values($parameters)),
                'validated' => $controller->validated(...\array_values($parameters)),
                'validationData' => $controller->validationData(...\array_values($parameters)),
                'value' => $controller->value(...\array_values($parameters)),
                'wantsJson' => $controller->wantsJson(...\array_values($parameters)),
                'wantsMarkdown' => $controller->wantsMarkdown(...\array_values($parameters)),
                'when' => $controller->when(...\array_values($parameters)),
                'whenEnum' => $controller->whenEnum(...\array_values($parameters)),
                'whenFilled' => $controller->whenFilled(...\array_values($parameters)),
                'whenHas' => $controller->whenHas(...\array_values($parameters)),
                'whenMissing' => $controller->whenMissing(...\array_values($parameters)),
                default => $controller->{$method}(...\array_values($parameters)),
            };
        }
        /**
         * Resolve the parameters for the controller.
         *
         * @param  mixed  $controller
         * @param  string  $method
         * @return array
         */
        protected function resolveParameters(\Illuminate\Routing\Route $route, $controller, $method)
        {
            return $this->resolveClassMethodDependencies($route->parametersWithoutNulls(), $controller, $method);
        }
        /**
         * Get the middleware for the controller instance.
         *
         * @param  \Illuminate\Routing\Controller  $controller
         * @param  string  $method
         * @return array
         */
        public function getMiddleware($controller, $method)
        {
            if (!\method_exists($controller, 'getMiddleware')) {
                return [];
            }
            return (new \Illuminate\Support\Collection($controller->getMiddleware()))->reject(fn($data) => static::methodExcludedByOptions($method, $data['options']))->pluck('middleware')->all();
        }
    }
}
