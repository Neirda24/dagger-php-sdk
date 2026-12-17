<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;
use Dagger\CollectionDelta;

#[Attribute\DaggerObject]
#[Attribute\Collection]
#[Attribute\Doc('Test suites by name, with members that do not keep the default names.')]
final class Suites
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
    #[Attribute\Doc('The names that these suites leave out of the suites they derive from.')]
    public function removed(): string
    {
        return implode(' ', $this->changes?->removedKeys() ?? []);
    }
}
