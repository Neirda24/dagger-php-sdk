<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;
use RuntimeException;

#[Attribute\DaggerObject]
final class Package
{
    #[Attribute\DaggerFunction]
    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    #[Attribute\DaggerFunction]
    #[Attribute\Check]
    public function verify(Packages $packages): void
    {
        if (!in_array($this->name, $packages->names, true)) {
            throw new RuntimeException("$this->name is not among the packages");
        }
    }
}
