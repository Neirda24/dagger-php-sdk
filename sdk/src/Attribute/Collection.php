<?php

declare(strict_types=1);

namespace Dagger\Attribute;

/** Marks an object as a collection of items, each with a unique key. */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Collection
{
}
