# Switon Binding Package

[![CI](https://img.shields.io/github/actions/workflow/status/switon-php/binding/ci.yml?branch=main&label=CI)](https://github.com/switon-php/binding/actions/workflows/ci.yml) [![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4)](https://www.php.net/)

How can a caller request 1 to 100 items while the application reserves zero for its own default?

Start with a PHP property. Add constraints as requirements grow. Switon Binding uses the declared default when the field is absent and validates the values callers supply.

## Installation

```bash
composer require switon/binding
```

## Quick Start

Inject `Switon\Binding\InputBinderInterface` as `$binder`.

```php
use Switon\Validating\Attribute\Range;

final class SearchInput
{
    #[Range(1, 100)]
    public int $limit = 0;
}

$default = $binder->bind(SearchInput::class, []);
$explicit = $binder->bind(SearchInput::class, ['limit' => '25']);
// $default->limit is 0. $explicit->limit is the integer 25.
```

Submitting `['limit' => 0]` fails the range check. The same PHP value is legal as an application default.

For a controller or command, `ArgumentsBinderInterface` builds the whole argument list. A parameter type can declare its own resolver with `#[ResolvedBy]`, so each action can ask for the finished object.

[Bind an action](docs/README.md#bind-action-arguments) · [Typed input](docs/README.md#typed-input) · [FAQ](docs/faq.md) · [Design](docs/design.md)

## License

MIT.
