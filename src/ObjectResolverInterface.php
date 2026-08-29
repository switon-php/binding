<?php

declare(strict_types=1);

namespace Switon\Binding;

use ReflectionParameter;

/**
 * Contract for object-typed value resolvers.
 *
 * Use when class/interface parameters need custom resolution before container fallback.
 *
 * Return false from hasResolver() to allow container fallback.
 *
 * @see \Switon\Binding\ScalarResolverInterface
 * @see \Switon\Binding\ObjectResolver
 */
interface ObjectResolverInterface
{
    /**
     * Returns whether this resolver chain owns the given object type.
     *
     * @param string $type Candidate object type from the parameter declaration.
     */
    public function hasResolver(string $type): bool;

    /**
     * Resolves one object parameter value.
     *
     * Once claimed, null is final for nullable parameters and an error for required ones.
     */
    public function resolve(ReflectionParameter $parameter, string $type): mixed;
}
