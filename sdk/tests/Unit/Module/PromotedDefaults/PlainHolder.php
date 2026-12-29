<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Module\PromotedDefaults;

use Dagger\Attribute\DaggerFunction;
use Dagger\Attribute\DaggerObject;
use Dagger\Attribute\ListOfType;

#[DaggerObject]
final class PlainHolder
{
    #[DaggerFunction]
    public function __construct(
        #[ListOfType('string')]
        public readonly array $list = ['default'],
        public readonly Plain $plain = new Plain(),
    ) {
    }
}
