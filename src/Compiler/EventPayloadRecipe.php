<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Source\Metadata;
use Elide\Source\Syntax;
use LogicException;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\If_;
use ReflectionClass;
use ReflectionException;

/** Only replace the object payload normalization. Dispatch remains native from deferral onward. */
final class EventPayloadRecipe
{
    public static function apply(Class_ $sdk, string $root): bool
    {
        $dispatch = $sdk->getMethod('dispatch');
        $parse = $sdk->getMethod('parseEventAndPayload');
        if ($dispatch?->stmts === null || ! NativeMethod::matches($dispatch, self::DISPATCH)
            || $parse === null || ! NativeMethod::matches($parse, self::PARSE, str_replace('$event::class', 'get_class($event)', self::PARSE))) {
            return false;
        }
        $arr = 'Illuminate\\Support\\Arr';
        try {
            $reflection = new ReflectionClass($arr);
            $file = $reflection->getFileName();
            $wrap = $reflection->getMethod('wrap');
            // Imported functions and inherited or trait methods can have the
            // same visible body while resolving helpers in a different scope.
            if ($reflection->getName() !== $arr || $wrap->getDeclaringClass()->getName() !== $arr
                || $file === false || $wrap->getFileName() !== $file || ! is_file($file)
                || ! in_array(Syntax::digest($file), [
                    '9da6dc4a87f77d70a3cb5f341ff712954ef7490fb8b28a45504ac37e80e819ed',
                    'f7bed29371936e33832d8ee6cc0f1cc31b44c33b22480a9db07446cf179b7a03',
                ], true)) {
                return false;
            }
        } catch (ReflectionException|LogicException) {
            return false;
        }
        // Pin the source bytes without forcing a particular runtime Arr class
        // during activation. A custom preloaded implementation stays native.
        Metadata::useFile($file);
        $expected = str_starts_with($file, $root.'/')
            ? '\\Elide\\Generated\\PROJECT_ROOT.'.var_export(substr($file, strlen($root)), true)
            : var_export($file, true);

        // Run the native parser once on an actual object. This preserves Arr
        // autoload and binds the two unqualified helpers in its wrap method.
        $prefix = GeneratedSyntax::method(str_replace('ARR_SOURCE', $expected, <<<'SOURCE'
public function payload()
{
    static $__elideObjectPayload;
    if ($__elideObjectPayload && $this::class === self::class && \is_object($event)) {
        $isEventObject = true;
        $parsedEvent = $event::class;
        $parsedPayload = [$event];
    } else {
        NATIVE;
        if ($__elideObjectPayload === null && $this::class === self::class && $isEventObject === true) {
            try {
                $__elideObjectPayload = (new \ReflectionFunction('function_exists'))->isInternal()
                    && (new \ReflectionFunction('is_object'))->isInternal()
                    && (new \ReflectionFunction('get_class'))->isInternal()
                    && (new \ReflectionFunction('is_null'))->isInternal()
                    && (new \ReflectionFunction('is_array'))->isInternal()
                    && ! \function_exists('Illuminate\\Support\\is_null')
                    && ! \function_exists('Illuminate\\Support\\is_array')
                    && (new \ReflectionClass(\Illuminate\Support\Arr::class))->getName() === \Illuminate\Support\Arr::class
                    && (new \ReflectionClass(\Illuminate\Support\Arr::class))->getFileName() === \Elide\Runtime\DefinitionPlan::frameworkFile(ARR_SOURCE);
            } catch (\ReflectionException) {
                $__elideObjectPayload = false;
            }
        }
    }
}
SOURCE));
        $branch = $prefix->stmts[1] ?? null;
        if (! $branch instanceof If_ || $branch->else === null) {
            throw new LogicException('Object event parser has no native branch.');
        }
        $branch->else->stmts[0] = $dispatch->stmts[0];
        $dispatch->stmts = [...$prefix->stmts, ...array_slice($dispatch->stmts, 1)];

        return true;
    }

    private const PARSE = <<<'SOURCE'
protected function parseEventAndPayload($event, $payload)
{
    if (is_object($event)) {
        [$payload, $event] = [[$event], $event::class];
    }
    return [$event, \Illuminate\Support\Arr::wrap($payload)];
}
SOURCE;

    private const DISPATCH = <<<'SOURCE'
public function dispatch($event, $payload = [], $halt = false)
{
    [$isEventObject, $parsedEvent, $parsedPayload] = [is_object($event), ...$this->parseEventAndPayload($event, $payload)];
    if ($this->shouldDeferEvent($parsedEvent)) {
        $this->deferredEvents[] = func_get_args();
        return null;
    }
    if ($isEventObject && $parsedPayload[0] instanceof \Illuminate\Contracts\Events\ShouldDispatchAfterCommit
        && ! is_null($transactions = $this->resolveTransactionManager())) {
        $transactions->addCallback(fn () => $this->invokeListeners($parsedEvent, $parsedPayload, $halt));
        return null;
    }
    return $this->invokeListeners($parsedEvent, $parsedPayload, $halt);
}
SOURCE;
}
