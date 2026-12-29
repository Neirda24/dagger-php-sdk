<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Module\PromotedDefaults;

use Dagger\Attribute\DaggerFunction;
use Dagger\Attribute\DaggerObject;
use Dagger\Attribute\ListOfType;

#[DaggerObject]
final readonly class PromotedReadonly
{
    #[DaggerFunction]
    public function __construct(
        #[ListOfType('string')]
        public array $list = ['default'],
    ) {
    }
}
