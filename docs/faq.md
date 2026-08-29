# Binding FAQ {#binding-faq}

Short answers for setup, configuration, and common binding issues.

> **Prerequisites:** [Binding Package](README.md)

## Getting Started {#getting-started}

### What is the difference between binding and invoker? {#binding-vs-invoker}

**Binding** builds the argument list. **Invoker** executes the callable.

### Do I need binding if I already know the callable? {#already-know-callable}

You need binding only when you still want the framework (or tests) to build arguments from input, builders, container state, or defaults.

### Where do parameter values come from? {#parameter-sources}

- Pre-fill hooks
- `ArgumentResolvable`
- `#[ResolvedBy]`
- **Container fallback** for unresolved objects
- **Scalars** through `InputInterface`
- Defaults and validation

Note: **`#[ShortOption]`** belongs to the **CLI option parser**, not `switon/binding`.
**`RequestBody`** and related attributes live in the **HTTP package**, but hydration uses binding.

### When should I use `InputBinderInterface`? {#when-inputbinder}

Use it when one resolver already has an **array payload** and needs a shared engine for **typed input hydration**.

### Why did an empty string pass `NotEmpty`? {#empty-default}

For `#[NotEmpty] public string $name = '';`, a missing key, `null` and `''` all select the trusted default. To require nonblank text, use `#[Trim, NotEmpty] public string $name;` without a default. See [scalar defaults](README.md#trusted-defaults).

### Is a nullable property with `#[Required]` useful? {#nullable-required}

For a scalar DTO property declared as `#[Required] public ?string $name;`, omitting the key yields null. Explicitly supplying null triggers the rule. A declared PHP default takes priority over both. For ordinary required input, use `public string $name;`. For an optional value, use `public ?string $name = null;`.

A nullable **method parameter** with `#[Required]` and no default rejects missing input. This distinction matters when moving a parameter into a DTO.

### Why does a null list element fail? {#null-items}

`#[ArrayOf('int')]` requires each supplied item to be non-null. A nullable array property can be omitted, but `[1, null]` produces an error at index 1. Earlier versions preserved null elements. Remove any placeholders before binding if they represent absent items.

## Builders and Resolvers {#builders-and-resolvers}

### When should I use `#[ResolvedBy]`? {#when-resolvedby}

Use it when several actions need the same input-to-object conversion. The resolver comes from the container and receives the reflected parameter and requested class.

### Why use `Page` as an example? {#why-page}

`Switon\Orm\Page` declares `#[ResolvedBy(PageResolver::class)]`. Its resolver reads `page` and `size` and enforces the pagination depth limit. An action can request `Page` without repeating that policy.

### How do I apply this to my own type? {#copy-page-pattern}

See the complete [PageSize resolver](README.md#resolvedby). Keep the attribute on the class and implement `ValueResolverInterface` on its resolver.

### When should I let the type build itself? {#when-argumentresolvable}

Implement `ArgumentResolvable::argumentResolve()` when the type can construct itself from the container alone. That path takes precedence over `#[ResolvedBy]`.

### Why was my object resolved from the container? {#object-container}

The built-in resolver searches the class and its parents for `#[ResolvedBy]`. It skips interfaces. When no resolver claims the type, the binder consults the container.

### How do I change scalar sourcing for many parameters? {#change-scalar-sourcing}

Replace `Switon\Binding\ScalarResolverInterface` for a shared policy. For a single action, an `ActionArgumentsResolving` listener can supply final values.

## Troubleshooting {#troubleshooting}

### Can my resolver return `null` as the final value? {#resolver-null}

A scalar resolver returning null requests fallback. An object resolver that claimed the type can return null only for a nullable parameter. It never retries through the container. A self-resolving type supplies the final value directly.

### Can I prefill `null` by index? {#null-by-index}

Yes. Both `$event->arguments[0] = null;` and `$event->arguments['name'] = null;` supply a final value. A name takes priority over an index. The listener is responsible for matching the method signature.

### Why do I get “Too many positional arguments”? {#too-many-positional}

Positional binding rejects extra values unless the **last unresolved scalar parameter** is typed as `array`.

### How does bare `--` affect array parameters? {#double-dash-trailing}

When input implements `PositionalInputInterface` and argv contains bare `--`, `getTrailing()` holds the tokens after it. The last unbound `array` parameter receives that list only; unbound optional scalars do not consume trailing tokens. Without `--`, that array still takes the remaining positionals.

### Does binding support union or intersection parameter types? {#union-intersection}

Use named types such as `int` or `?string`. A union or intersection on an action parameter or a bound public property raises `UnsupportedParameterTypeException`. The check runs before the resolving event, so prefilling does not bypass it. An array-accepting constructor uses a separate path.

### How should I test binding-heavy code? {#testing}

Test business logic by calling methods with **explicit arguments**. Exercise binding itself through binding, HTTP, or CLI suites only when **argument construction** is what you mean to test.
