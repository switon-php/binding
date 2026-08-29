<?php

declare(strict_types=1);

namespace Switon\Binding;

use ReflectionProperty;

/**
 * Binds array input data into a typed input object and validates attribute constraints.
 *
 * Use when resolvers should share one typed-input binding and validation engine.
 *
 * Declare constraints on typed public properties. Declared scalar defaults are trusted
 * even outside the allowed range. ArrayOf rejects null elements. EqualTo compares
 * the current object's raw fields.
 *
 * Road-signs:
 * - HTTP input classes: RequestBody / RequestQuery
 * - integer and boolean conversion: Type
 * - typed array elements: ArrayOf
 * - cross-field comparison: EqualTo
 * - validation defaults / errors: Defaults / ValidateFailedException
 *
 * @see \Switon\Http\Attribute\RequestBody
 * @see \Switon\Http\Attribute\RequestQuery
 * @see \Switon\Validating\ValidatorInterface
 * @see \Switon\Validating\Attribute\Type
 * @see \Switon\Validating\Attribute\ArrayOf
 * @see \Switon\Validating\Attribute\EqualTo
 * @see \Switon\Validating\Attribute\Defaults
 * @see \Switon\Validating\Exception\ValidateFailedException
 * @see \Switon\Binding\InputBinder
 */
interface InputBinderInterface
{
    /**
     * A non-nullable scalar input property without a default is required.
     * For a scalar property with a declared default, a missing key, null or an
     * empty string selects that default before normalization and validation.
     * Supplied 0, '0' and false still go through conversion and constraints.
     *
     * @template TInput of object
     * @param class-string<TInput> $type Input class name
     * @param array<string, mixed> $source Input source data
     *
     * @return TInput
     *
     * @throws Exception\UnsupportedParameterTypeException For a union or intersection property.
     * @throws \Switon\Validating\Exception\ValidateFailedException With dotted paths for nested fields.
     */
    public function bind(string $type, array $source): object;

    /**
     * Normalize one raw property value using property attributes.
     *
     * @param ReflectionProperty $property Target property metadata
     * @param mixed $value Raw input value
     *
     * @return mixed Normalized value
     */
    public function normalizePropertyInput(ReflectionProperty $property, mixed $value): mixed;
}
