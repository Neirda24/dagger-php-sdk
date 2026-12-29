<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Unsupported;

use Dagger\Attribute;

abstract class InheritedRefusal
{
    #[Attribute\DaggerFunction]
    public function inherited(?string $tag): string
    {
        return (string) $tag;
    }
}
