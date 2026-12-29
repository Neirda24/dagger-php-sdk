<?php

declare(strict_types=1);

namespace Dagger\Service\Serialisation;

use JMS\Serializer\Context;
use JMS\Serializer\Exclusion\ExclusionStrategyInterface;
use JMS\Serializer\Metadata\ClassMetadata;
use JMS\Serializer\Metadata\PropertyMetadata;

use function in_array;

/** Skips properties of the root object, defaults included: the caller sets them, and a readonly one only once. */
final readonly class SkippedProperties implements ExclusionStrategyInterface
{
    private const ROOT_DEPTH = 1;

    /** @param string[] $names */
    public function __construct(private array $names)
    {
    }

    public function shouldSkipClass(ClassMetadata $metadata, Context $context): bool
    {
        return false;
    }

    public function shouldSkipProperty(PropertyMetadata $property, Context $context): bool
    {
        return $context->getDepth() === self::ROOT_DEPTH && in_array($property->name, $this->names, true);
    }
}
