<?php

declare(strict_types=1);

namespace Dagger\Module;

use JMS\Serializer\EventDispatcher\EventSubscriberInterface;
use JMS\Serializer\EventDispatcher\ObjectEvent;
use JMS\Serializer\Metadata\StaticPropertyMetadata;
use JMS\Serializer\Visitor\SerializationVisitorInterface;
use WeakMap;

/** The opaque base the engine gives each collection object, kept to give back with the object. */
final readonly class CollectionBases implements EventSubscriberInterface
{
    /** The state key of the base, which the engine reads and never shows as a field. */
    public const FIELD = '__daggerCollectionBase';

    /** @var WeakMap<object, string> */
    private WeakMap $bases;

    public function __construct()
    {
        $this->bases = new WeakMap();
    }

    public static function getSubscribedEvents(): array
    {
        return [
            [
                'event' => 'serializer.post_serialize',
                'method' => 'onPostSerialize',
                'format' => 'json',
                'priority' => 0,
            ],
        ];
    }

    public function remember(object $collection, string $base): void
    {
        $this->bases[$collection] = $base;
    }

    public function of(object $collection): ?string
    {
        return $this->bases[$collection] ?? null;
    }

    /** A copy of the receiver that a function returns keeps the receiver's base, as a copy does in the other SDKs. */
    public function inherit(object $receiver, mixed $result): void
    {
        if (
            !is_object($result)
            || $result::class !== $receiver::class
            || isset($this->bases[$result])
            || !isset($this->bases[$receiver])
        ) {
            return;
        }

        $this->bases[$result] = $this->bases[$receiver];
    }

    public function onPostSerialize(ObjectEvent $event): void
    {
        $base = $this->of($event->getObject());
        $visitor = $event->getVisitor();
        if ($base === null || !$visitor instanceof SerializationVisitorInterface) {
            return;
        }

        $visitor->visitProperty(new StaticPropertyMetadata('', self::FIELD, $base), $base);
    }
}
