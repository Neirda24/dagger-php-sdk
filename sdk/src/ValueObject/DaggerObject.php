<?php

declare(strict_types=1);

namespace Dagger\ValueObject;

use Dagger\Attribute;
use Dagger\CollectionDelta;
use Dagger\Exception\RegistrationError\Invalid;
use Dagger\Exception\RegistrationError\MissingAttribute;
use Dagger\TypeDefKind;

final readonly class DaggerObject
{
    private const KEY_KINDS = [
        TypeDefKind::STRING_KIND,
        TypeDefKind::INTEGER_KIND,
        TypeDefKind::FLOAT_KIND,
        TypeDefKind::BOOLEAN_KIND,
        TypeDefKind::SCALAR_KIND,
        TypeDefKind::ENUM_KIND,
    ];

    private const OPERATIONS = ['keys', 'list', 'get', 'subset'];

    /**
     * @var array<string, DaggerField>
     *            name => DaggerField
     */
    public array $daggerFields;

    /**
     * @var array<string, DaggerFunction>
     *            name => DaggerFunction
     */
    public array $daggerFunctions;

    /**
     * @param DaggerField[] $fields
     * @param DaggerFunction[] $functions
     */
    public function __construct(
        public string $name,
        public string $description = '',
        array $fields = [],
        array $functions = [],
        public ?string $deprecated = null,
        public bool $collection = false,
    ) {
        if ($this->deprecated !== null && $this->isInterface()) {
            throw Invalid::cannotBeDeprecated($this->name, 'an interface', 'its functions');
        }

        $this->ensureUniqueNames($fields, $functions);

        $this->daggerFields = array_combine(
            array_map(fn($f) => $f->name, $fields),
            $fields,
        );

        $this->daggerFunctions = array_combine(
            array_map(fn($f) => $f->name, $functions),
            $functions,
        );

        $this->validateCollection();
    }

    /**
     * @throws \RuntimeException
     * - if missing DaggerObject Attribute
     * - if any DaggerFunction parameter type is unsupported
     * - if any DaggerFunction return type is unsupported
     * @throws Invalid if it is a deprecated interface or one of its DaggerFunctions is invalid
     */
    public static function fromReflection(\ReflectionClass $class): self
    {
        if (empty($class->getAttributes(Attribute\DaggerObject::class))) {
            throw new \RuntimeException('class is not a DaggerObject');
        }

        $description = (current($class
            ->getAttributes(Attribute\Doc::class)) ?: null)
            ?->newInstance()
            ->description
            ?? '';

        self::validateCollectionMarkers($class);

        $fieldReflections = array_filter(
            $class->getProperties(\ReflectionProperty::IS_PUBLIC),
            DaggerField::isExposed(...),
        );

        $daggerFields = array_map(
            fn($r) => DaggerField::fromReflection($r),
            $fieldReflections,
        );

        $methodReflections = array_filter(
            $class->getMethods(\ReflectionMethod::IS_PUBLIC),
            fn($m) => !empty($m->getAttributes(Attribute\DaggerFunction::class)),
        );

        $daggerFunctions = array_map(
            fn($r) => DaggerFunction::fromReflection($r),
            $methodReflections,
        );

        $collection = $class->getAttributes(Attribute\Collection::class) !== [];
        if ($collection && !$class->isInterface() && !self::keepsCollectionBase($class)) {
            throw Invalid::collectionBase($class->name);
        }

        return new self(
            name: $class->name,
            description: $description,
            fields: $daggerFields,
            functions: $daggerFunctions,
            deprecated: (current($class
                ->getAttributes(Attribute\Deprecated::class)) ?: null)
                ?->newInstance()
                ?->reason,
            collection: $collection,
        );
    }

    public function isInterface(): bool
    {
        return interface_exists($this->name);
    }

    public function requiresConstruction(): bool
    {
        return ! empty($this->daggerFields);
    }

    public function hasConstructor(): bool
    {
        return ! empty(array_filter(
            $this->daggerFunctions,
            fn($f) => $f->isConstructor(),
        ));
    }

    /**
     * @param DaggerField[] $fields
     * @param DaggerFunction[] $functions
     */
    private static function ensureUniqueNames(
        array $fields,
        array $functions,
    ): void {
        $fields = array_combine(
            array_map(fn($f) => $f->name, $fields),
            array_map(fn($f) => ucfirst($f->name), $fields),
        );
        $functions = array_combine(
            array_map(fn($f) => $f->name, $functions),
            array_map(fn($f) => ucfirst($f->name), $functions),
        );

        while ($fields !== []) {
            $name = array_key_last($fields);
            $nameNormalized = array_pop($fields);

            foreach ($fields as $other => $otherNormalized) {
                if ($otherNormalized === $nameNormalized) {
                    throw new \RuntimeException(
                        "Fields; '$name' and '$other' conflict",
                    );
                }
            }

            foreach ($functions as $other => $otherNormalized) {
                if ($otherNormalized === $nameNormalized) {
                    throw new \RuntimeException(
                        "Field; '$name' conflicts with function; '$other'",
                    );
                }
            }
        }

        while ($functions !== []) {
            $name = array_key_last($functions);
            $nameNormalized = array_pop($functions);

            foreach ($functions as $other => $otherNormalized) {
                if ($otherNormalized === $nameNormalized) {
                    throw new \RuntimeException(
                        "Functions; '$name' and '$other' conflict",
                    );
                }
            }
        }
    }

    /** A collection marker sits on the kind of member it marks, and #[Get] beside #[DaggerFunction]. */
    private static function validateCollectionMarkers(\ReflectionClass $class): void
    {
        $markers = ['Keys' => Attribute\Keys::class, 'Get' => Attribute\Get::class, 'Delta' => Attribute\Delta::class];
        $members = [
            ...$class->getProperties(\ReflectionProperty::IS_PUBLIC),
            ...$class->getMethods(\ReflectionMethod::IS_PUBLIC),
        ];

        foreach ($members as $member) {
            $isMethod = $member instanceof \ReflectionMethod;
            foreach ($markers as $marker => $attribute) {
                if ($member->getAttributes($attribute) === []) {
                    continue;
                }

                if ($isMethod !== ($marker === 'Get')) {
                    throw Invalid::collectionMemberKind(
                        $class->name,
                        $member->name,
                        $isMethod ? 'method' : 'property',
                        $marker,
                        $isMethod
                            ? 'A collection ' . strtolower($marker) . ' member must be a stored property'
                            : 'A collection get member must be a function',
                    );
                }

                if ($isMethod && $member->getAttributes(Attribute\DaggerFunction::class) === []) {
                    throw MissingAttribute::collectionMember($member->name, $attribute);
                }
            }
        }
    }

    /** A parent's private property is part of the state too. */
    private static function keepsCollectionBase(\ReflectionClass $class): bool
    {
        do {
            if ($class->hasProperty('__daggerCollectionBase')) {
                return true;
            }
        } while ($class = $class->getParentClass());

        return false;
    }

    /** The members that make this object a collection, by the rules the engine checks at load. */
    private function validateCollection(): void
    {
        $marked = [
            'Keys' => array_keys(array_filter($this->daggerFields, static fn($f) => $f->collectionKeys)),
            'Get' => array_keys(array_filter($this->daggerFunctions, static fn($f) => $f->collectionGet)),
            'Delta' => array_keys(array_filter($this->daggerFields, static fn($f) => $f->collectionDelta)),
        ];

        if (!$this->collection) {
            foreach ($marked as $marker => $names) {
                if ($names !== []) {
                    throw Invalid::collectionMember($this->name, (string) $names[0], $marker);
                }
            }

            return;
        }

        if ($this->isInterface()) {
            throw Invalid::collectionInterface($this->name);
        }

        $keysRule = 'Expose a property named keys, or mark one #[Keys]';
        $keys = $this->daggerFields[$this->collectionMember('keys', $marked['Keys'])]
            ?? throw Invalid::collectionMissing($this->name, 'keys', $keysRule);
        $getRule = 'Expose a function named get, or mark one #[Get]';
        $get = $this->daggerFunctions[$this->collectionMember('get', $marked['Get'])]
            ?? throw Invalid::collectionMissing($this->name, 'get', $getRule);
        $delta = $this->daggerFields[$this->collectionMember('delta', $marked['Delta'])] ?? null;

        $this->validateGet($get, $this->keyType($keys));

        if ($delta !== null && !($delta->type instanceof Type && $delta->type->name === CollectionDelta::class)) {
            throw Invalid::collectionDelta($this->name, $delta->name, self::typeName($delta->type));
        }

        foreach ($this->daggerFunctions as $function) {
            if ($function !== $get && in_array(lcfirst($function->name), self::OPERATIONS, true)) {
                throw Invalid::collectionOperation($this->name, $function->name);
            }
        }
    }

    /**
     * The member marked for role, or the one the engine looks for without a marker.
     *
     * @param list<int|string> $marked
     */
    private function collectionMember(string $role, array $marked): string
    {
        if (count($marked) > 1) {
            throw Invalid::collectionMembers($this->name, $role, array_map(strval(...), $marked));
        }

        return (string) ($marked[0] ?? $role);
    }

    private function keyType(DaggerField $keys): Type
    {
        $element = $keys->type instanceof ListOfType && !$keys->type->nullable ? $keys->type->subtype : null;
        $isKey = $element instanceof Type
            && !$element->nullable
            && in_array($element->typeDefKind, self::KEY_KINDS, true);

        return $isKey ? $element : throw Invalid::collectionKeys($this->name, $keys->name);
    }

    private function validateGet(DaggerFunction $get, Type $keyType): void
    {
        $arguments = array_values($get->arguments);
        $count = count($arguments);
        $argument = $arguments[0] ?? null;
        $returns = $get->returnType;

        $problem = match (true) {
            $count !== 1 => "takes $count arguments",
            !$argument->type instanceof Type || $argument->type->nullable || $argument->type->name !== $keyType->name
                => "takes '" . self::typeName($argument->type) . "', and the keys are '$keyType->name'",
            !$returns instanceof Type || $returns->nullable || $returns->typeDefKind !== TypeDefKind::OBJECT_KIND
                => "returns '" . self::typeName($returns) . "'",
            default => null,
        };

        if ($problem !== null) {
            throw Invalid::collectionGet($this->name, $get->name, $problem);
        }
    }

    private static function typeName(ListOfType|Type $type): string
    {
        return $type instanceof ListOfType ? 'array' : ($type->nullable ? '?' : '') . $type->name;
    }
}
