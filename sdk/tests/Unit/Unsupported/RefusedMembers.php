<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Unsupported;

use Dagger\Attribute;

#[Attribute\DaggerObject]
abstract class RefusedMembers
{
    #[Attribute\DaggerFunction]
    public array $field;

    #[Attribute\DaggerFunction]
    abstract public function argument(array $list): string;

    #[Attribute\DaggerFunction]
    abstract public function returned(): array;

    #[Attribute\DaggerFunction, Attribute\Check]
    abstract public function role(?string $tag): string;

    #[Attribute\DaggerFunction]
    abstract public function accepted(string $tag): string;
}
