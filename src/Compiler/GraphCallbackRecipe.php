<?php

declare(strict_types=1);

namespace Elide\Compiler;

/** Requires the ContainerCallbackPolicy proof of callback methods and plain storage. */
final class GraphCallbackRecipe
{
    public static function condition(string $abstract, string $object = '$object'): string
    {
        // FormRequestServiceProvider and ApplicationBuilder provide the required
        // keys. ContextServiceProvider (console) and loadViewsFrom are optional.
        // Counts plus distinct live keys prove the complete sets, in any order.
        $common = strtr(<<<'SOURCE'
isset($this->resolvingCallbacks[\Illuminate\Foundation\Http\FormRequest::class],
    $this->afterResolvingCallbacks[\Illuminate\Contracts\Console\Kernel::class],
    $this->afterResolvingCallbacks[\Illuminate\Contracts\Http\Kernel::class],
    $this->afterResolvingCallbacks[\Illuminate\Contracts\Validation\ValidatesWhenResolved::class])
&& \is_string(ABSTRACT) && \is_object(OBJECT)
&& ! isset($this->resolvingCallbacks[ABSTRACT]) && ! isset($this->afterResolvingCallbacks[ABSTRACT])
&& (isset($this->resolvingCallbacks[\Illuminate\Log\Context\Repository::class])
    ? \count($this->resolvingCallbacks) === 2 && ! (OBJECT instanceof \Illuminate\Log\Context\Repository)
    : \count($this->resolvingCallbacks) === 1)
&& (isset($this->afterResolvingCallbacks['view'])
    ? \count($this->afterResolvingCallbacks) === 4 && ! (OBJECT instanceof \view)
    : \count($this->afterResolvingCallbacks) === 3)
&& ! (OBJECT instanceof \Illuminate\Foundation\Http\FormRequest)
&& ! (OBJECT instanceof \Illuminate\Contracts\Console\Kernel)
&& ! (OBJECT instanceof \Illuminate\Contracts\Http\Kernel)
&& ! (OBJECT instanceof \Illuminate\Contracts\Validation\ValidatesWhenResolved)
SOURCE, ['ABSTRACT' => $abstract, 'OBJECT' => $object]);

        return 'isset($this->globalResolvingCallbacks, $this->resolvingCallbacks, $this->globalAfterResolvingCallbacks, $this->afterResolvingCallbacks)'.
            ' && $this->globalResolvingCallbacks === [] && $this->globalAfterResolvingCallbacks === []'.
            ' && (($this->resolvingCallbacks === [] && $this->afterResolvingCallbacks === [])'.
            ' || (\\is_array($this->resolvingCallbacks) && \\is_array($this->afterResolvingCallbacks)'.
            ' && (('.$common.') || \\Elide\\Runtime\\CallbackRelevance::unrelated('.$abstract.', '.$object.', $this->resolvingCallbacks, $this->afterResolvingCallbacks))))';
    }
}
