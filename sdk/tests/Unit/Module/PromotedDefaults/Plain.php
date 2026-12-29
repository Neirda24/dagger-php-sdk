<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Module\PromotedDefaults;

final class Plain
{
    public function __construct(
        public readonly string $list = 'default',
    ) {
    }
}
