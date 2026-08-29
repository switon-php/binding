# Design Rationale {#design-rationale}

`switon/binding` standardizes **how argument values are built**, separate from **how the callable runs**.

## See also {#see-also}

- [Binding Package](README.md) — usage, boundaries, and configuration
- [FAQ](faq.md#binding-faq) — common questions and troubleshooting

---

## Why This Exists {#why-this-exists}

A dispatcher knows which method to call before it knows what to pass. A page object can come from request values, a logger from the container and a command argument from the remaining CLI tokens. Binding assembles these in method order.

## Separate From Invoker {#separate-invoker}

`switon/binding` prepares values. `switon/invoker` runs the chosen callable and its method hooks. A binding failure happens before method guards and interceptors begin.

## Scalars Versus Objects {#scalars-objects-separate}

A parameter named `logger` should still receive the application's logger even if the input contains a key named `logger`. The binder routes named object types through type-specific builders or the container before resolving scalar inputs.

## Type-Owned Resolution {#type-owned-resolution}

A class such as `Switon\Orm\Page` can name its builder once with `#[ResolvedBy]`. That builder can inspect the target parameter, which lets the same type respect action-specific limits.

## Typed Input Hydration {#input-lives-here}

The transport chooses the array. The binder converts and checks each supplied value before assigning it. If conversion fails, skipping assignment lets the next field run. Otherwise PHP could throw a property type error and hide the remaining diagnostics.

Nested objects share one error map, but each comparison reads the original fields of its own object. This keeps `EqualTo` independent of property order and prevents one list item from reading a sibling's values.

## Add constraints as requirements emerge {#progressive-constraints}

Start with a native PHP declaration. Add a constraint when a business rule appears. A developer-provided default is trusted, even when it falls outside the range accepted from external input.

| Requirement | Scalar property declaration |
| --- | --- |
| Start with a page size of 20 | `public int $limit = 20;` |
| Cap a caller's choice at 100 | `#[Max(100)] public int $limit = 20;` |
| Require a positive choice | `#[Range(1, 100)] public int $limit = 20;` |
| Reserve zero for the server's own policy | `#[Range(1, 100)] public int $limit = 0;` |
| Require the caller to choose | `#[Range(1, 100)] public int $limit;` |

The fourth declaration makes the distinction visible. The server can choose zero. A caller sending zero cannot. Applying the same range check to both would force the application to introduce a separate flag just to express that difference.

[Binding selects a PHP default](README.md#trusted-defaults) before running rules. The [Validation Defaults rule](https://github.com/switon-php/validation/blob/main/docs/design.md#trusted-defaults) runs inside the chain, so later rules check its result.

## Hooks {#why-hooks-exist}

Use `ActionArgumentsResolving` to supply a value the framework already knows. Prefilled values skip validation. Use `ActionArgumentsResolved` to inspect or adjust the final positional list.

## Input Ownership {#input-interface-outside}

`Switon\Core\InputInterface` supplies named values. A source implementing `PositionalInputInterface` also provides positional and trailing tokens. The CLI parser decides where the separator occurs.
