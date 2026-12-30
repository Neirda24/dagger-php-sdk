<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;
use Dagger\CollectionDelta;
use Dagger\Module\CollectionBase;

#[Attribute\DaggerObject]
#[Attribute\Collection]
#[Attribute\Doc('Packages by name.')]
class Packages
{
    use CollectionBase;

    /** @var list<string> */
    #[Attribute\DaggerFunction]
    #[Attribute\Keys]
    #[Attribute\ListOfType('string')]
    public array $names;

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

    /** @return list<Packages> */
    #[Attribute\DaggerFunction]
    #[Attribute\ReturnsListOfType(Packages::class)]
    public function copies(): array
    {
        return [clone $this, new Packages($this->names)];
    }

    #[Attribute\DaggerFunction]
    public function copyOf(Packages $packages): Packages
    {
        return clone $packages;
    }
}
