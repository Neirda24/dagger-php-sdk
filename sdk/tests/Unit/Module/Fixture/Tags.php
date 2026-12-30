<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;
use Dagger\Module\CollectionBase;

#[Attribute\DaggerObject]
#[Attribute\Collection]
final readonly class Tags
{
    use CollectionBase;

    /** @param list<string> $keys */
    public function __construct(
        #[Attribute\DaggerFunction]
        #[Attribute\ListOfType('string')]
        public array $keys,
    ) {
    }

    #[Attribute\DaggerFunction]
    public function get(string $name): Package
    {
        return new Package($name);
    }

    #[Attribute\DaggerFunction]
    public function copy(): Tags
    {
        return clone $this;
    }

    #[Attribute\DaggerFunction]
    public function fresh(): Tags
    {
        return new Tags($this->keys);
    }
}
