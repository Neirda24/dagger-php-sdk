<?php

declare(strict_types=1);

namespace Dagger\Attribute;

/** Marks the function that returns a collection's item for a key. */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class Get
{
}
