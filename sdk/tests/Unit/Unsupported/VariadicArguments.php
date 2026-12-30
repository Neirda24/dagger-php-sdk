<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Unsupported;

use Dagger\Attribute;
use Dagger\Directory;

#[Attribute\DaggerObject]
interface VariadicArguments
{
    #[Attribute\DaggerFunction]
    public function __construct(#[Attribute\DefaultPath('.')] Directory ...$dirs);

    #[Attribute\DaggerFunction]
    public function path(#[Attribute\DefaultPath('.')] Directory ...$dirs): string;

    #[Attribute\DaggerFunction]
    public function ignore(#[Attribute\Ignore('vendor')] Directory ...$dirs): string;
}
