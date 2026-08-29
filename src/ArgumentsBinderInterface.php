<?php

declare(strict_types=1);

namespace Switon\Binding;

use ReflectionMethod;
use Switon\Core\Attribute\AiEntry;

/**
 * Defines contract for binding method arguments before invocation.
 *
 * Listeners may prefill final values by name or index, including null. Objects use
 * ArgumentResolvable, then a type-owned resolver, then container lookup. A scalar null
 * requests fallback. A claimed object type never falls back to the container.
 * Methods without parameters return an empty list without dispatching events.
 *
 * Road-signs:
 * - argument overrides: ActionArgumentsResolving
 * - custom object resolution: ArgumentResolvable / ResolvedBy
 * - typed input validation: InputBinderInterface
 * - resolved arguments: ActionArgumentsResolved
 *
 * @see \Switon\Binding\ArgumentResolvable
 * @see \Switon\Binding\Attribute\ResolvedBy
 * @see \Switon\Binding\InputBinderInterface
 * @see \Switon\Binding\ArgumentsBinder
 * @see \Switon\Binding\ArgumentsBinderInterface::resolve()
 * @see \Switon\Binding\Event\ActionArgumentsResolving
 * @see \Switon\Binding\Event\ActionArgumentsResolved
 */
#[AiEntry('parameter-injection', 'binding', 'argument-binding')]
interface ArgumentsBinderInterface
{
    /**
     * Resolves invocation arguments for a reflected method.
     *
     * @param ReflectionMethod $rMethod Method to resolve
     *
     * @return array<int, mixed> Resolved arguments in parameter order
     *
     * @throws Exception\UnsupportedParameterTypeException For untyped, union or intersection parameters, checked before events.
     * @throws \Switon\Validating\Exception\ValidateFailedException For invalid input.
     */
    public function resolve(ReflectionMethod $rMethod): array;
}
