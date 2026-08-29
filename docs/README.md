# Binding Package {#binding-package}

| Starting point | Entry point | Result |
| --- | --- | --- |
| An array and an input class | `Switon\Binding\InputBinderInterface::bind()` | A populated object |
| A reflected action or command | `Switon\Binding\ArgumentsBinderInterface::resolve()` | Arguments in parameter order |

## Installation {#installation}

Requires PHP 8.3 or later.

```bash
composer require switon/binding
```

## Quick Start {#quick-start}

### Bind Action Arguments {#bind-action-arguments}

A dispatcher that already knows its controller and action can pass the resolved list to [Invoker](https://github.com/switon-php/invoker/blob/main/docs/README.md). The example assumes both services are injected and the application supplies its input source.

```php
$method = new \ReflectionMethod($controller, $action);
$arguments = $argumentsBinder->resolve($method);
$result = $invoker->invoke([$controller, $action], $arguments);
```

For a method with parameters, the binder checks that each parameter has a named type, then follows this order.

1. `ActionArgumentsResolving` listeners can supply final values by name or index. A name wins if both are set. Supplied values skip normal resolution and validation.
2. Object types implementing `ArgumentResolvable` build themselves. Otherwise the binder checks for a [type resolver](#resolvedby), then consults the container if none applies.
3. The scalar resolver supplies candidates. A missing candidate uses a declared parameter default or goes through required checks. Supplied candidates undergo conversion and validation.
4. `ActionArgumentsResolved` listeners can adjust the completed list. A parameterless method returns `[]` without either event.

## Core Concepts {#core-concepts}

### `#[ResolvedBy]` {#resolvedby}

A recurring value such as a page size can own one construction rule across actions. Put the attribute on the concrete class. Switon also searches its parent classes.

```php
namespace App;

use ReflectionParameter;
use Switon\Binding\Attribute\ResolvedBy;
use Switon\Binding\ValueResolverInterface;
use Switon\Core\Attribute\Autowired;
use Switon\Core\InputInterface;

#[ResolvedBy(PageSizeResolver::class)]
final class PageSize
{
    public function __construct(public readonly int $limit)
    {
    }
}

final class PageSizeResolver implements ValueResolverInterface
{
    #[Autowired] protected InputInterface $input;

    public function resolve(ReflectionParameter $parameter, string $type): PageSize
    {
        $size = (int)$this->input->get('size', 20);
        return new PageSize(max(1, min(100, $size)));
    }
}
```

An action declaring `indexAction(PageSize $size)` receives a finished object. This example clamps the input. Use `Range` on a typed property when an out-of-range choice should produce a field error instead.

### Container Values {#container-values}

The built-in object resolver looks for `#[ResolvedBy]` on classes. Interface dependencies normally go to the container. If an object resolver claims a type, its result is final. A null result is accepted for a nullable parameter and raises an exception for a required one.

### Scalar Input {#scalar-input}

`ScalarResolver` asks `Switon\Core\InputInterface` for the exact name, then its snake_case form. An array supplied for a non-array parameter contributes its last element. With positional input, unbound parameters can take remaining tokens. See [CLI trailing arguments](faq.md#double-dash-trailing).

Named boolean inputs use flag semantics. A present flag without a value means true. Nonempty text is true for `1`, `yes`, `on` and `true`, ignoring case. Other nonempty text becomes false. The scalar resolver performs this step before the parameter's `Type` constraint.

### Typed Input {#typed-input}

In HTTP, `#[RequestBody]`, `#[RequestQuery]` and `#[RequestData]` select the source array. Outside HTTP, call `$binder->bind(InputClass::class, $data)` directly.

For a normal input class, Binding visits public properties, skips `#[Autowired]` dependencies and ignores extra keys. A scalar property with supplied data goes through input normalization, conversion and then its remaining constraints. `Date` handles date conversion. Otherwise an explicit `Type` takes precedence over the PHP type.

```php
use Switon\Validating\Attribute\Type;

final class OptionsInput
{
    #[Type('bool', true: ['Y'], false: ['N'])]
    public bool $enabled;
}

$options = $binder->bind(OptionsInput::class, ['enabled' => 'N']);
// $options->enabled is false.
```

The conversion result must fit the PHP property. Failed fields are skipped during assignment so other errors can be collected. Catch `Switon\Validating\Exception\ValidateFailedException` and use `getErrors()` for paths such as `items.0.name`.

Nested input classes are populated recursively. `#[ArrayOf(ItemInput::class)]` binds each object in a list. Null elements fail at their original index, even when the array property itself is nullable. An explicit empty list keeps a declared `[]` default, including when `minItems` is positive.

Inside a nested object, `EqualTo('code')` reads that object's original `code` value. In a list, each item has its own comparison scope. The error still uses the full path, such as `items.1.repeat`.

A class with a constructor accepting an array or iterable first and only optional parameters after it receives the entire array directly. That constructor owns its own validation.

### Can a default fall outside the allowed range? {#trusted-defaults}

Yes. Suppose the application uses `0` to mean "use the server's own limit", while callers may request 1 to 100 items.

```php
use Switon\Validating\Attribute\Range;

final class ListInput
{
    #[Range(1, 100)]
    public int $limit = 0;
}
```

With `Switon\Binding\InputBinderInterface` injected as `$binder`, compare `$binder->bind(ListInput::class, [])` with `$binder->bind(ListInput::class, ['limit' => 0])`.

| Raw input for `limit` | Result |
| --- | --- |
| Missing, `null` or `''` | Keeps the trusted PHP default `0`. No constraints run. |
| `0`, `'0'` or `false` | Converts to integer zero and fails `Range`. |
| `'25'` | Converts to integer `25` and passes. |
| `101` | Fails `Range`. |

This decision happens before normalization for scalar properties with a declared default. Whitespace is supplied input. If `Trim` turns it into `''`, a following `NotEmpty` can still reject it.

To require a limit, remove `= 0` from the non-nullable property. See [how the declaration evolves](design.md#progressive-constraints).

### Option Discovery {#option-discovery}

Use `ScalarResolverInterface` to change scalar sourcing across the application. Use `ObjectResolverInterface` for an application-wide object policy. For one class, prefer `#[ResolvedBy]`.

## Keep in Mind {#keep-in-mind}

- A readonly constructor-built value and a writable property-based input have different construction paths. Use writable properties for automatic assignment.
- The root object counts toward the ten-level nesting limit. A deeper object raises `InputBindingNestingDepthExceededException`.

## Next {#next}

- [Troubleshoot missing values and CLI input](faq.md#troubleshooting)
- [Why binding and invocation are separate](design.md#separate-invoker)
- [Validation rules](https://github.com/switon-php/validation/blob/main/docs/README.md#built-in-constraints)
