<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;
use Dagger\CollectionDelta;
use Dagger\Module\CollectionBase;

#[Attribute\DaggerObject]
#[Attribute\Collection]
#[Attribute\Doc('Test suites by name, with members that do not keep the default names.')]
final class Suites
{
    use CollectionBase;

    /** @var list<string> */
    #[Attribute\Keys]
    #[Attribute\ListOfType('string')]
    public array $names;

    #[Attribute\Delta]
    public ?CollectionDelta $changes = null;

    /** @param list<string> $names */
    public function __construct(array $names)
    {
        $this->names = $names;
    }

    #[Attribute\DaggerFunction]
    #[Attribute\Get]
    #[Attribute\Doc('The suite with this name.')]
    public function suite(string $name): Suite
    {
        return new Suite($name);
    }

    #[Attribute\DaggerFunction]
    #[Attribute\Doc('These suites without the one with this name.')]
    public function without(string $name): Suites
    {
        $suites = clone $this;
        $suites->names = array_values(array_diff($this->names, [$name]));

        return $suites;
    }

    #[Attribute\DaggerFunction]
    #[Attribute\Doc('Suites that do not derive from these, without the one with this name.')]
    public function newWithout(string $name): Suites
    {
        return new Suites(array_values(array_diff($this->names, [$name])));
    }

    #[Attribute\DaggerFunction]
    #[Attribute\Doc('The names that these suites leave out of the suites they derive from.')]
    public function removed(): string
    {
        return implode(' ', $this->changes?->removedKeys() ?? []);
    }
}
