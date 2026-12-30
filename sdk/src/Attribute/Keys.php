<?php

declare(strict_types=1);

namespace Dagger\Attribute;

/** Marks the stored property that holds a collection's keys. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Keys
{
}
