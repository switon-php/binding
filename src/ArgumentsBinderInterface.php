<?php

declare(strict_types=1);

namespace Switon\Binding;

use ReflectionMethod;
use Switon\Core\Attribute\AiEntry;

/**
 * Method argument binding builds the positional argument list before invocation.
 *
 * Objects use `ArgumentResolvable`, then a type-owned resolver, then container lookup.
 * A claimed object type never falls back to the container. For scalar parameters,
 * a null resolver result selects the declared default before validation.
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
     * Parameterless methods return `[]` without events. Otherwise, `ActionArgumentsResolving`
     * may supply final values, including null. Names win over positions and supplied
     * values bypass validation. Edits in `ActionArgumentsResolved` are returned as supplied.
     *
     * @return array<int, mixed> Resolved arguments in parameter order
     *
     * @throws Exception\UnsupportedParameterTypeException For untyped, union or intersection parameters, checked before events.
     * @throws \Switon\Validating\Exception\ValidateFailedException For invalid input.
     */
    public function resolve(ReflectionMethod $rMethod): array;
}
