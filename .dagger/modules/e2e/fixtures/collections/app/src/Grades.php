<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;
use Dagger\Module\CollectionBase;

#[Attribute\DaggerObject]
#[Attribute\Collection]
#[Attribute\Doc('Grades by level, with members that keep the default names.')]
final class Grades
{
    use CollectionBase;

    /** @var list<Level> */
    #[Attribute\DaggerFunction]
    #[Attribute\ListOfType(Level::class)]
    public array $keys;

    /** @param list<Level> $keys */
    public function __construct(array $keys)
    {
        $this->keys = $keys;
    }

    #[Attribute\DaggerFunction]
    #[Attribute\Doc('The grade at this level.')]
    public function get(Level $level): Grade
    {
        return new Grade($level);
    }
}
