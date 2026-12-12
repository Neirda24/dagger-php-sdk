<?php

declare(strict_types=1);

namespace Dagger\Attribute;

/** Marks the property that receives the keys added and removed relative to the collection the module returns. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Delta
{
}
