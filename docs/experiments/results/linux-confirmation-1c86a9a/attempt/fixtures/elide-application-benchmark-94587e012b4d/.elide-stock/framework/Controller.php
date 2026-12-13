<?php

namespace Illuminate\Routing;

use BadMethodCallException;
if (\Elide\Runtime\FrameworkOverlay::prepare('Illuminate\Routing\Controller', array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Controller.php'), array(), array('Illuminate\Routing\Controller' => array('external' => '/home/runner/work/_temp/elide-confirmation-49050621321-1/preparation/frozen/vendor/laravel/framework/src/Illuminate/Routing/Controller.php', 'parent' => NULL, 'traits' => array(), 'interfaces' => array(), 'instantiable' => false)), array())) {
    abstract class Controller
    {
        /**
         * The middleware registered on the controller.
         *
         * @var array
         */
        protected $middleware = [];
        /**
         * Register middleware on the controller.
         *
         * @param  \Closure|array|string  $middleware
         * @return \Illuminate\Routing\ControllerMiddlewareOptions
         */
        public function middleware($middleware, array $options = [])
        {
            foreach ((array) $middleware as $m) {
                $this->middleware[] = ['middleware' => $m, 'options' => &$options];
            }
            return new \Illuminate\Routing\ControllerMiddlewareOptions($options);
        }
        /**
         * Get the middleware assigned to the controller.
         *
         * @return array
         */
        public function getMiddleware()
        {
            return $this->middleware;
        }
        /**
         * Execute an action on the controller.
         *
         * @param  string  $method
         * @param  array  $parameters
         * @return \Symfony\Component\HttpFoundation\Response
         */
        public function callAction($method, $parameters)
        {
            return match ($method) {
                '__invoke' => $this->__invoke(...\array_values($parameters)),
                'accepts' => $this->accepts(...\array_values($parameters)),
                'acceptsAnyContentType' => $this->acceptsAnyContentType(...\array_values($parameters)),
                'acceptsHtml' => $this->acceptsHtml(...\array_values($parameters)),
                'acceptsJson' => $this->acceptsJson(...\array_values($parameters)),
                'acceptsMarkdown' => $this->acceptsMarkdown(...\array_values($parameters)),
                'ajax' => $this->ajax(...\array_values($parameters)),
                'all' => $this->all(...\array_values($parameters)),
                'allFiles' => $this->allFiles(...\array_values($parameters)),
                'anyFilled' => $this->anyFilled(...\array_values($parameters)),
                'array' => $this->array(...\array_values($parameters)),
                'attributes' => $this->attributes(...\array_values($parameters)),
                'authorize' => $this->authorize(...\array_values($parameters)),
                'bearerToken' => $this->bearerToken(...\array_values($parameters)),
                'boolean' => $this->boolean(...\array_values($parameters)),
                'callAction' => $this->callAction(...\array_values($parameters)),
                'capture' => $this->capture(...\array_values($parameters)),
                'clamp' => $this->clamp(...\array_values($parameters)),
                'collect' => $this->collect(...\array_values($parameters)),
                'cookie' => $this->cookie(...\array_values($parameters)),
                'create' => $this->create(...\array_values($parameters)),
                'createFrom' => $this->createFrom(...\array_values($parameters)),
                'createFromBase' => $this->createFromBase(...\array_values($parameters)),
                'createFromGlobals' => $this->createFromGlobals(...\array_values($parameters)),
                'date' => $this->date(...\array_values($parameters)),
                'dd' => $this->dd(...\array_values($parameters)),
                'decodedPath' => $this->decodedPath(...\array_values($parameters)),
                'dump' => $this->dump(...\array_values($parameters)),
                'duplicate' => $this->duplicate(...\array_values($parameters)),
                'enableHttpMethodParameterOverride' => $this->enableHttpMethodParameterOverride(...\array_values($parameters)),
                'enum' => $this->enum(...\array_values($parameters)),
                'enums' => $this->enums(...\array_values($parameters)),
                'except' => $this->except(...\array_values($parameters)),
                'exists' => $this->exists(...\array_values($parameters)),
                'expectsJson' => $this->expectsJson(...\array_values($parameters)),
                'failOnUnknownFields' => $this->failOnUnknownFields(...\array_values($parameters)),
                'file' => $this->file(...\array_values($parameters)),
                'filled' => $this->filled(...\array_values($parameters)),
                'filterPrecognitiveRules' => $this->filterPrecognitiveRules(...\array_values($parameters)),
                'fingerprint' => $this->fingerprint(...\array_values($parameters)),
                'flash' => $this->flash(...\array_values($parameters)),
                'flashExcept' => $this->flashExcept(...\array_values($parameters)),
                'flashOnly' => $this->flashOnly(...\array_values($parameters)),
                'float' => $this->float(...\array_values($parameters)),
                'fluent' => $this->fluent(...\array_values($parameters)),
                'flush' => $this->flush(...\array_values($parameters)),
                'flushMacros' => $this->flushMacros(...\array_values($parameters)),
                'flushState' => $this->flushState(...\array_values($parameters)),
                'format' => $this->format(...\array_values($parameters)),
                'fullUrl' => $this->fullUrl(...\array_values($parameters)),
                'fullUrlIs' => $this->fullUrlIs(...\array_values($parameters)),
                'fullUrlWithQuery' => $this->fullUrlWithQuery(...\array_values($parameters)),
                'fullUrlWithoutQuery' => $this->fullUrlWithoutQuery(...\array_values($parameters)),
                'get' => $this->get(...\array_values($parameters)),
                'getAcceptableContentTypes' => $this->getAcceptableContentTypes(...\array_values($parameters)),
                'getAllowedHttpMethodOverride' => $this->getAllowedHttpMethodOverride(...\array_values($parameters)),
                'getBasePath' => $this->getBasePath(...\array_values($parameters)),
                'getBaseUrl' => $this->getBaseUrl(...\array_values($parameters)),
                'getCharsets' => $this->getCharsets(...\array_values($parameters)),
                'getClientIp' => $this->getClientIp(...\array_values($parameters)),
                'getClientIps' => $this->getClientIps(...\array_values($parameters)),
                'getContent' => $this->getContent(...\array_values($parameters)),
                'getContentTypeFormat' => $this->getContentTypeFormat(...\array_values($parameters)),
                'getDefaultLocale' => $this->getDefaultLocale(...\array_values($parameters)),
                'getETags' => $this->getETags(...\array_values($parameters)),
                'getEncodings' => $this->getEncodings(...\array_values($parameters)),
                'getFormat' => $this->getFormat(...\array_values($parameters)),
                'getHost' => $this->getHost(...\array_values($parameters)),
                'getHttpHost' => $this->getHttpHost(...\array_values($parameters)),
                'getHttpMethodParameterOverride' => $this->getHttpMethodParameterOverride(...\array_values($parameters)),
                'getLanguages' => $this->getLanguages(...\array_values($parameters)),
                'getLocale' => $this->getLocale(...\array_values($parameters)),
                'getMethod' => $this->getMethod(...\array_values($parameters)),
                'getMiddleware' => $this->getMiddleware(...\array_values($parameters)),
                'getMimeType' => $this->getMimeType(...\array_values($parameters)),
                'getMimeTypes' => $this->getMimeTypes(...\array_values($parameters)),
                'getPassword' => $this->getPassword(...\array_values($parameters)),
                'getPathInfo' => $this->getPathInfo(...\array_values($parameters)),
                'getPayload' => $this->getPayload(...\array_values($parameters)),
                'getPort' => $this->getPort(...\array_values($parameters)),
                'getPreferredFormat' => $this->getPreferredFormat(...\array_values($parameters)),
                'getPreferredLanguage' => $this->getPreferredLanguage(...\array_values($parameters)),
                'getProtocolVersion' => $this->getProtocolVersion(...\array_values($parameters)),
                'getQueryString' => $this->getQueryString(...\array_values($parameters)),
                'getRealMethod' => $this->getRealMethod(...\array_values($parameters)),
                'getRelativeUriForPath' => $this->getRelativeUriForPath(...\array_values($parameters)),
                'getRequestFormat' => $this->getRequestFormat(...\array_values($parameters)),
                'getRequestUri' => $this->getRequestUri(...\array_values($parameters)),
                'getRouteResolver' => $this->getRouteResolver(...\array_values($parameters)),
                'getScheme' => $this->getScheme(...\array_values($parameters)),
                'getSchemeAndHttpHost' => $this->getSchemeAndHttpHost(...\array_values($parameters)),
                'getScriptName' => $this->getScriptName(...\array_values($parameters)),
                'getSession' => $this->getSession(...\array_values($parameters)),
                'getStructuredSuffixFormat' => $this->getStructuredSuffixFormat(...\array_values($parameters)),
                'getTrustedHeaderSet' => $this->getTrustedHeaderSet(...\array_values($parameters)),
                'getTrustedHosts' => $this->getTrustedHosts(...\array_values($parameters)),
                'getTrustedProxies' => $this->getTrustedProxies(...\array_values($parameters)),
                'getUri' => $this->getUri(...\array_values($parameters)),
                'getUriForPath' => $this->getUriForPath(...\array_values($parameters)),
                'getUser' => $this->getUser(...\array_values($parameters)),
                'getUserInfo' => $this->getUserInfo(...\array_values($parameters)),
                'getUserResolver' => $this->getUserResolver(...\array_values($parameters)),
                'handle' => $this->handle(...\array_values($parameters)),
                'has' => $this->has(...\array_values($parameters)),
                'hasAny' => $this->hasAny(...\array_values($parameters)),
                'hasCookie' => $this->hasCookie(...\array_values($parameters)),
                'hasFile' => $this->hasFile(...\array_values($parameters)),
                'hasHeader' => $this->hasHeader(...\array_values($parameters)),
                'hasMacro' => $this->hasMacro(...\array_values($parameters)),
                'hasPreviousSession' => $this->hasPreviousSession(...\array_values($parameters)),
                'hasSession' => $this->hasSession(...\array_values($parameters)),
                'header' => $this->header(...\array_values($parameters)),
                'host' => $this->host(...\array_values($parameters)),
                'httpHost' => $this->httpHost(...\array_values($parameters)),
                'image' => $this->image(...\array_values($parameters)),
                'initialize' => $this->initialize(...\array_values($parameters)),
                'input' => $this->input(...\array_values($parameters)),
                'instance' => $this->instance(...\array_values($parameters)),
                'integer' => $this->integer(...\array_values($parameters)),
                'interval' => $this->interval(...\array_values($parameters)),
                'ip' => $this->ip(...\array_values($parameters)),
                'ips' => $this->ips(...\array_values($parameters)),
                'is' => $this->is(...\array_values($parameters)),
                'isAttemptingPrecognition' => $this->isAttemptingPrecognition(...\array_values($parameters)),
                'isFromTrustedProxy' => $this->isFromTrustedProxy(...\array_values($parameters)),
                'isJson' => $this->isJson(...\array_values($parameters)),
                'isMethod' => $this->isMethod(...\array_values($parameters)),
                'isMethodCacheable' => $this->isMethodCacheable(...\array_values($parameters)),
                'isMethodIdempotent' => $this->isMethodIdempotent(...\array_values($parameters)),
                'isMethodSafe' => $this->isMethodSafe(...\array_values($parameters)),
                'isNoCache' => $this->isNoCache(...\array_values($parameters)),
                'isNotFilled' => $this->isNotFilled(...\array_values($parameters)),
                'isPrecognitive' => $this->isPrecognitive(...\array_values($parameters)),
                'isSecure' => $this->isSecure(...\array_values($parameters)),
                'isXmlHttpRequest' => $this->isXmlHttpRequest(...\array_values($parameters)),
                'json' => $this->json(...\array_values($parameters)),
                'keys' => $this->keys(...\array_values($parameters)),
                'macro' => $this->macro(...\array_values($parameters)),
                'matchesType' => $this->matchesType(...\array_values($parameters)),
                'merge' => $this->merge(...\array_values($parameters)),
                'mergeIfMissing' => $this->mergeIfMissing(...\array_values($parameters)),
                'messages' => $this->messages(...\array_values($parameters)),
                'method' => $this->method(...\array_values($parameters)),
                'middleware' => $this->middleware(...\array_values($parameters)),
                'missing' => $this->missing(...\array_values($parameters)),
                'mixin' => $this->mixin(...\array_values($parameters)),
                'model' => $this->model(...\array_values($parameters)),
                'modelOrFail' => $this->modelOrFail(...\array_values($parameters)),
                'models' => $this->models(...\array_values($parameters)),
                'normalizeQueryString' => $this->normalizeQueryString(...\array_values($parameters)),
                'offsetExists' => $this->offsetExists(...\array_values($parameters)),
                'offsetGet' => $this->offsetGet(...\array_values($parameters)),
                'offsetSet' => $this->offsetSet(...\array_values($parameters)),
                'offsetUnset' => $this->offsetUnset(...\array_values($parameters)),
                'old' => $this->old(...\array_values($parameters)),
                'only' => $this->only(...\array_values($parameters)),
                'overrideGlobals' => $this->overrideGlobals(...\array_values($parameters)),
                'path' => $this->path(...\array_values($parameters)),
                'pjax' => $this->pjax(...\array_values($parameters)),
                'post' => $this->post(...\array_values($parameters)),
                'preferSafeContent' => $this->preferSafeContent(...\array_values($parameters)),
                'prefers' => $this->prefers(...\array_values($parameters)),
                'prefetch' => $this->prefetch(...\array_values($parameters)),
                'query' => $this->query(...\array_values($parameters)),
                'replace' => $this->replace(...\array_values($parameters)),
                'root' => $this->root(...\array_values($parameters)),
                'route' => $this->route(...\array_values($parameters)),
                'routeIs' => $this->routeIs(...\array_values($parameters)),
                'rules' => $this->rules(...\array_values($parameters)),
                'safe' => $this->safe(...\array_values($parameters)),
                'schemeAndHttpHost' => $this->schemeAndHttpHost(...\array_values($parameters)),
                'secure' => $this->secure(...\array_values($parameters)),
                'segment' => $this->segment(...\array_values($parameters)),
                'segments' => $this->segments(...\array_values($parameters)),
                'server' => $this->server(...\array_values($parameters)),
                'session' => $this->session(...\array_values($parameters)),
                'setAllowedHttpMethodOverride' => $this->setAllowedHttpMethodOverride(...\array_values($parameters)),
                'setContainer' => $this->setContainer(...\array_values($parameters)),
                'setDefaultLocale' => $this->setDefaultLocale(...\array_values($parameters)),
                'setDefaultRequestLocale' => $this->setDefaultRequestLocale(...\array_values($parameters)),
                'setFactory' => $this->setFactory(...\array_values($parameters)),
                'setFormat' => $this->setFormat(...\array_values($parameters)),
                'setJson' => $this->setJson(...\array_values($parameters)),
                'setLaravelSession' => $this->setLaravelSession(...\array_values($parameters)),
                'setLocale' => $this->setLocale(...\array_values($parameters)),
                'setMethod' => $this->setMethod(...\array_values($parameters)),
                'setRedirector' => $this->setRedirector(...\array_values($parameters)),
                'setRequestFormat' => $this->setRequestFormat(...\array_values($parameters)),
                'setRequestLocale' => $this->setRequestLocale(...\array_values($parameters)),
                'setRouteResolver' => $this->setRouteResolver(...\array_values($parameters)),
                'setSession' => $this->setSession(...\array_values($parameters)),
                'setSessionFactory' => $this->setSessionFactory(...\array_values($parameters)),
                'setTrustedHosts' => $this->setTrustedHosts(...\array_values($parameters)),
                'setTrustedProxies' => $this->setTrustedProxies(...\array_values($parameters)),
                'setUserResolver' => $this->setUserResolver(...\array_values($parameters)),
                'setValidator' => $this->setValidator(...\array_values($parameters)),
                'str' => $this->str(...\array_values($parameters)),
                'string' => $this->string(...\array_values($parameters)),
                'toArray' => $this->toArray(...\array_values($parameters)),
                'ulid' => $this->ulid(...\array_values($parameters)),
                'unless' => $this->unless(...\array_values($parameters)),
                'uri' => $this->uri(...\array_values($parameters)),
                'url' => $this->url(...\array_values($parameters)),
                'user' => $this->user(...\array_values($parameters)),
                'userAgent' => $this->userAgent(...\array_values($parameters)),
                'uuid' => $this->uuid(...\array_values($parameters)),
                'validateResolved' => $this->validateResolved(...\array_values($parameters)),
                'validated' => $this->validated(...\array_values($parameters)),
                'validationData' => $this->validationData(...\array_values($parameters)),
                'value' => $this->value(...\array_values($parameters)),
                'wantsJson' => $this->wantsJson(...\array_values($parameters)),
                'wantsMarkdown' => $this->wantsMarkdown(...\array_values($parameters)),
                'when' => $this->when(...\array_values($parameters)),
                'whenEnum' => $this->whenEnum(...\array_values($parameters)),
                'whenFilled' => $this->whenFilled(...\array_values($parameters)),
                'whenHas' => $this->whenHas(...\array_values($parameters)),
                'whenMissing' => $this->whenMissing(...\array_values($parameters)),
                default => $this->{$method}(...\array_values($parameters)),
            };
        }
        /**
         * Handle calls to missing methods on the controller.
         *
         * @param  string  $method
         * @param  array  $parameters
         * @return mixed
         *
         * @throws \BadMethodCallException
         */
        public function __call($method, $parameters)
        {
            throw new \BadMethodCallException(\sprintf('Method %s::%s does not exist.', static::class, $method));
        }
    }
}
