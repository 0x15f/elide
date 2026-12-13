<?php

declare(strict_types=1);

namespace Elide\Compiler;

use Elide\Source\Syntax;
use PhpParser\Node;
use ReflectionClass;

/** Skip only the proven no-op constructor in a warm, empty newInstance([], true) call. */
final class ModelHydrationRecipe
{
    private const SDK = [
        'Model' => '5125fa5c4baa14d1fd6e0eb3091ec007bb3760bda9f03f9e603d0dd83a2dcf22',
        'Concerns\\HasAttributes' => '7b9163b91a121dfc1f4b81d7a4b60c2b179e540e9315da86a2f4b3f6175dab59',
        'Concerns\\HasRelationships' => '2600c5244eec45c22c9f47c198421e756b1b2e222a5019a011b4929f7428081a',
        'Concerns\\HasTimestamps' => '25ec1bf4a0be4595f82064e534fd42fdaa62013ef6ce5a79d5a136304f44aa7a',
        'Concerns\\HidesAttributes' => 'dcf48f883c8970de4481eed0029724e280766a3a0e7c6cce3016df849079353c',
        'Concerns\\GuardsAttributes' => 'dfd8cc7fc2d3bdbc709a7fa105fc0adff0d6d21468e99428e725e0d760658617',
    ];

    private const INITIALIZERS = ['initializeHasAttributes', 'initializeHasRelationships', 'initializeHasTimestamps', 'initializeHidesAttributes', 'initializeGuardsAttributes'];

    private const ELOQUENT = 'Illuminate\\Database\\Eloquent\\';

    public static function method(ReflectionClass $class, Node\Stmt\Class_ $node): ?Node\Stmt\ClassMethod
    {
        $base = $class->getParentClass();
        if (! $class->isFinal() || ! $base || $base->getName() !== self::ELOQUENT.'Model' || $class->getAttributes() || $class->getTraits()) {
            return null;
        }
        foreach ($class->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() === $class->getName()
                && ($base->hasMethod($method->name) || $method->getAttributes() || str_starts_with($method->name, '__'))) {
                return null;
            }
        }
        foreach ($node->getProperties() as $property) {
            foreach ($property->props as $prop) {
                if (! in_array($prop->name->name, ['table', 'connection', 'timestamps', 'dateFormat', 'casts', 'guarded', 'fillable'], true)
                    || ! self::literal($prop->default)) {
                    return null;
                }
            }
        }
        foreach (self::SDK as $name => $hash) {
            $declaration = new ReflectionClass(self::ELOQUENT.$name);
            $file = $declaration->getFileName();
            if ($declaration->name !== self::ELOQUENT.$name || ! $file || Syntax::digest($file) !== $hash) {
                return null;
            }
        }

        $defaults = $class->getDefaultProperties();
        if (! is_array($defaults['casts']) || ! in_array($defaults['guarded'], [[], ['*']], true)
            || ! is_bool($defaults['timestamps']) || $defaults['fillable'] !== []) {
            return null;
        }
        foreach ($defaults['casts'] as $key => $cast) {
            if (! is_string($key) || ! is_string($cast)) {
                return null;
            }
        }

        // Warmed null entries matter. A missing key would run reflection and populate the cache.
        $keys = ['Table@', 'Appends@columns', 'Touches@relations', 'Hidden@columns', 'Visible@columns', 'Fillable@columns', 'WithoutIncrementing@', 'Refreshes@columns'];
        if ($defaults['dateFormat'] === null) {
            $keys[] = 'DateFormat@format';
        }
        if ($defaults['timestamps']) {
            $keys[] = 'WithoutTimestamps@';
        }
        if ($defaults['guarded'] === ['*']) {
            $keys[] = 'Unguarded@';
            $keys[] = 'Guarded@columns';
        }
        if ($defaults['connection'] === null) {
            $keys[] = 'Connection@name';
        }
        $guards = [];
        foreach ($keys as $suffix) {
            $key = var_export($class->name.'@'.self::ELOQUENT.'Attributes\\'.$suffix, true);
            $guards[] = '\\array_key_exists('.$key.', $metadata) && $metadata['.$key.'] === null';
        }
        foreach (['array_key_exists', 'count', 'Concerns\\count', 'Concerns\\array_merge', 'Concerns\\is_object', 'Concerns\\is_array'] as $helper) {
            if (function_exists(self::ELOQUENT.$helper)) {
                return null;
            }
            $guards[] = '! \\function_exists('.var_export(self::ELOQUENT.$helper, true).')';
        }

        // Defaults already match the constructor result. Do not reuse instances or bypass
        // the second fill, live cast merge, connection or table resolution. Laravel still
        // performs setRawAttributes, syncOriginal and retrieved events in newFromBuilder.
        return GeneratedSyntax::method(strtr(<<<'BODY'
public function newInstance($attributes = [], $exists = false)
{
    if ($attributes === [] && $exists === true && \is_array(static::$booted) && isset(static::$booted[self::class])
        && \is_array(static::$traitInitializers) && (static::$traitInitializers[self::class] ?? null) === INITIALIZERS
        && \is_array($metadata = static::$classAttributes)
        && ($metadata[self::class.'@defaults'] ?? null) === false
        && ($metadata[self::class.'@overrides'] ?? null) === ['table' => false, 'connection' => false]
        && GUARDS) {
        unset($metadata);
        $model = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $model->exists = true;
        $model->setConnection($this->getConnectionName());
        $model->setTable($this->getTable());
        $model->mergeCasts($this->casts);
        $model->fill([]);
        return $model;
    }
    unset($metadata);
    return parent::newInstance($attributes, $exists);
}
BODY, ['INITIALIZERS' => var_export(self::INITIALIZERS, true), 'GUARDS' => implode(' && ', $guards)]));
    }

    private static function literal(?Node\Expr $value): bool
    {
        if ($value instanceof Node\Expr\Array_) {
            foreach ($value->items as $item) {
                if ($item->unpack || $item->byRef || ($item->key !== null && ! $item->key instanceof Node\Scalar\String_) || ! $item->value instanceof Node\Scalar\String_) {
                    return false;
                }
            }

            return true;
        }

        return $value instanceof Node\Scalar\String_ || ($value instanceof Node\Expr\ConstFetch && in_array(strtolower($value->name->toString()), ['true', 'false', 'null'], true));
    }
}
