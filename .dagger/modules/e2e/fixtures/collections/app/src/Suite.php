<?php

declare(strict_types=1);

namespace DaggerModule;

use Dagger\Attribute;
use RuntimeException;

#[Attribute\DaggerObject]
#[Attribute\Doc('A test suite.')]
final class Suite
{
    #[Attribute\DaggerFunction]
    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    #[Attribute\DaggerFunction]
    #[Attribute\Check]
    #[Attribute\Doc('Fails on purpose, with the suites that the run leaves out.')]
    public function report(Suites $suites): void
    {
        throw new RuntimeException(sprintf(
            'suite=%s keys=[%s] removed=[%s]',
            $this->name,
            implode(' ', $suites->names),
            implode(' ', $suites->changes?->removedKeys() ?? []),
        ));
    }
}
