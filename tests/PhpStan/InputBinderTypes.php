<?php

declare(strict_types=1);

namespace Switon\Binding\Tests\PhpStan;

use Switon\Binding\InputBinder;
use Switon\Binding\InputBinderInterface;

use function PHPStan\Testing\assertType;

final class SearchInput
{
    public string $query;
}

function checkBinding(InputBinderInterface $binder, InputBinder $concrete): void
{
    $data = ['query' => 'switon'];
    assertType(SearchInput::class, $binder->bind(SearchInput::class, $data));
    assertType(SearchInput::class, $concrete->bind(SearchInput::class, $data));
}
