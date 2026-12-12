<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;

#[Attribute\DaggerObject]
#[Attribute\Doc('A grade.')]
final class Grade
{
    #[Attribute\DaggerFunction]
    public string $level;

    public function __construct(Level $level)
    {
        $this->level = $level->name;
    }

    #[Attribute\DaggerFunction]
    #[Attribute\Check]
    #[Attribute\Doc('Passes for every level.')]
    public function graded(): void
    {
    }
}
