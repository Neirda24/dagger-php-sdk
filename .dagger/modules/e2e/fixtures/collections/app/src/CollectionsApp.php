<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;

#[Attribute\DaggerObject]
#[Attribute\Doc('Collections keyed by strings and by enum values.')]
class CollectionsApp
{
    #[Attribute\DaggerFunction]
    public function suites(): Suites
    {
        return new Suites(['a', 'b']);
    }

    #[Attribute\DaggerFunction]
    public function grades(): Grades
    {
        return new Grades([Level::Low, Level::High]);
    }
}
