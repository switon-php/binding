<?php

declare(strict_types=1);

namespace Switon\Binding;

use ReflectionParameter;

/**
 * Defines contract for parameter-specific value object builders.
 *
 * Use when a value object class declares <code>#[ResolvedBy(...)]</code> and should be populated by one resolver.
 *
 * A selected builder owns the result. Return null only for a nullable parameter.
 *
 * @see \Switon\Binding\Attribute\ResolvedBy
 * @see \Switon\Binding\ObjectResolver::resolve()
 */
interface ValueResolverInterface
{
    /**
     * Builds the final parameter value.
     *
     * @param ReflectionParameter $parameter Reflected parameter metadata
     * @param string $type Resolved class-string type (named type only)
     *
     * @return mixed Final argument value. The binder does not retry through the container.
     */
    public function resolve(ReflectionParameter $parameter, string $type): mixed;
}
