<?php

declare(strict_types=1);

namespace Dagger\Attribute;

/** How long the engine keeps the function's result: never, session, or a duration such as 24h. */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class Cache
{
    public const NEVER = 'never';
    public const SESSION = 'session';

    public function __construct(
        public string $policy,
    ) {
    }
}
