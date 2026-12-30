<?php

declare(strict_types=1);

namespace Dagger\Module;

use Dagger\Exception\RegistrationError\Invalid;
use Dagger\Service\FindsDaggerObjects;
use Dagger\TypeDefKind;
use Dagger\ValueObject\Argument;
use Dagger\ValueObject\DaggerEnum;
use Dagger\ValueObject\DaggerFunction;
use Dagger\ValueObject\DaggerObject;
use Dagger\ValueObject\Type;
use Dagger\Workspace;

final readonly class Description
{
    /**
     * @param list<DaggerObject> $objects
     * @param list<DaggerEnum> $enums
     * @throws Invalid if a check requires a collection that never encloses its object
     */
    public function __construct(
        public array $objects = [],
        public array $enums = [],
    ) {
        $this->validateEnclosingCollections();
    }

    public static function fromDirectory(string $directory): self
    {
        $found = (new FindsDaggerObjects())($directory);

        // The directory walk has no defined order, and a second generation must
        // write the same bytes.
        usort($found, static fn($a, $b) => strcmp($a->name, $b->name));

        return new self(
            array_values(array_filter($found, static fn($d) => $d instanceof DaggerObject)),
            array_values(array_filter($found, static fn($d) => $d instanceof DaggerEnum)),
        );
    }

    /** The engine drops a check whose required collection is not among the parents of its object. */
    private function validateEnclosingCollections(): void
    {
        foreach ($this->objects as $object) {
            foreach ($object->daggerFunctions as $function) {
                foreach ($function->withCheck ? $function->arguments : [] as $argument) {
                    $type = $argument->type;
                    if (!$argument->isRequired() || !$type instanceof Type || !$type->isCollection()) {
                        continue;
                    }
                    if (!in_array($object->name, $this->reachableFrom($type->name), true)) {
                        throw Invalid::checkOutsideCollection(
                            $object->name,
                            $function->name,
                            $argument->name,
                            $type->name,
                        );
                    }
                }
            }
        }
    }

    /**
     * The object and those the engine finds under it (dagger/dagger core/artifact_collection.go, walkArtifactNodes).
     *
     * @return list<string>
     */
    private function reachableFrom(string $name): array
    {
        $objects = array_column($this->objects, null, 'name');
        $reached = [$name];
        for ($i = 0; $i < count($reached); $i++) {
            $object = $objects[$reached[$i]] ?? null;
            if ($object === null) {
                continue;
            }
            foreach (self::children($object) as $child) {
                if (!in_array($child, $reached, true)) {
                    $reached[] = $child;
                }
            }
        }

        return $reached;
    }

    /** @return list<string> */
    private static function children(DaggerObject $object): array
    {
        $get = $object->collection ? self::getFunction($object) : null;
        $functions = array_filter(
            $object->daggerFunctions,
            static fn($function) => !$function->isConstructor()
                && ($function === $get || !self::needsCaller($function)),
        );
        // The engine replaces the fields of a collection with its own.
        $types = [
            ...array_column($object->collection ? [] : $object->daggerFields, 'type'),
            ...array_column($functions, 'returnType'),
        ];

        $children = [];
        foreach ($types as $type) {
            if ($type instanceof Type && !$type->nullable && $type->typeDefKind === TypeDefKind::OBJECT_KIND) {
                $children[] = $type->name;
            }
        }

        return $children;
    }

    private static function getFunction(DaggerObject $collection): DaggerFunction
    {
        foreach ($collection->daggerFunctions as $function) {
            if ($function->collectionGet) {
                return $function;
            }
        }

        return $collection->daggerFunctions['get'];
    }

    private static function needsCaller(DaggerFunction $function): bool
    {
        return array_filter(
            $function->arguments,
            static fn(Argument $argument) => $argument->isRequired()
                && !($argument->type instanceof Type && $argument->type->name === Workspace::class),
        ) !== [];
    }
}
