<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;
use Dagger\CollectionDelta;

#[Attribute\DaggerObject]
#[Attribute\Collection]
#[Attribute\Doc('Packages by name.')]
final class Packages
{
    /** @var list<string> */
    #[Attribute\DaggerFunction]
    #[Attribute\Keys]
    #[Attribute\ListOfType('string')]
    public array $names;

    #[Attribute\DaggerFunction]
    #[Attribute\Delta]
    public ?CollectionDelta $changes = null;

    /** @param list<string> $names */
    public function __construct(array $names = [])
    {
        $this->names = $names;
    }

    #[Attribute\DaggerFunction]
    #[Attribute\Get]
    public function get(string $name): Package
    {
        return new Package($name);
    }

    #[Attribute\DaggerFunction]
    public function without(string $name): Packages
    {
        $packages = clone $this;
        $packages->names = array_values(array_diff($this->names, [$name]));

        return $packages;
    }

    #[Attribute\DaggerFunction]
    public function fresh(): Packages
    {
        return new Packages($this->names);
    }
}
