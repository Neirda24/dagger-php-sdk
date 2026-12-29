<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Module\PromotedDefaults;

use Dagger\Attribute\DaggerFunction;
use Dagger\Attribute\DaggerObject;
use Dagger\Attribute\ListOfType;

#[DaggerObject]
final class PromotedOptional
{
    #[DaggerFunction]
    public function __construct(
        #[ListOfType('string')]
        private readonly array $list = ['private'],
        private readonly PromotedReadonly $object = new PromotedReadonly(['nested']),
    ) {
    }

    #[DaggerFunction]
    public function joined(): string
    {
        return implode(',', [...$this->list, ...$this->object->list]);
    }
}
