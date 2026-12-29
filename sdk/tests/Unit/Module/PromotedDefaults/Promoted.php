<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Module\PromotedDefaults;

use Dagger\Attribute\DaggerFunction;
use Dagger\Attribute\DaggerObject;
use Dagger\Attribute\ListOfType;
use DaggerModule\Helper;

#[DaggerObject]
class Promoted
{
    #[DaggerFunction]
    public function __construct(
        #[ListOfType('string')]
        public readonly array $required,
        #[ListOfType('string')]
        public readonly array $list = ['default'],
        #[ListOfType('string')]
        public readonly ?array $nullableList = ['default'],
        #[ListOfType('string')]
        public array $writableList = ['default'],
        public readonly Helper $object = new Helper('default'),
        public readonly string $scalar = 'default',
    ) {
    }

    #[DaggerFunction]
    public function joined(): string
    {
        return implode(',', $this->list);
    }
}
