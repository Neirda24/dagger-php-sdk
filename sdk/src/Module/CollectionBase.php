<?php

declare(strict_types=1);

namespace Dagger\Module;

/** Keeps the collection that a collection derives from: a clone derives from the same one, a new object from none. */
trait CollectionBase
{
    /** The engine's opaque ID, saved under this name with the rest of the state. */
    // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore
    private readonly string $__daggerCollectionBase;
}
