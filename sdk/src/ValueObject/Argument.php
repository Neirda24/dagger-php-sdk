<?php

declare(strict_types=1);

namespace Dagger\ValueObject;

use Dagger\Attribute;
use Dagger\Client\IdAble;
use Dagger\Container;
use Dagger\Exception\RegistrationError\Invalid;
use Dagger\Exception\RegistrationError\MissingAttribute;
use Dagger\Exception\UnsupportedType;
use Dagger\Json;
use ReflectionNamedType;
use ReflectionParameter;
use RuntimeException;

final readonly class Argument
{
    public function __construct(
        public string $name,
        public string $description,
        public ListOfType|Type $type,
        public ?Json $default = null,
        public ?string $defaultPath = null,
        public ?array $ignore = null,
        public ?string $deprecated = null,
        public ?string $defaultAddress = null,
    ) {
        if (!$type->nullable && $this->default == new Json('null')) {
            throw new RuntimeException(sprintf(
                'Non-nullable argument "%s" should not default to null.' .
                ' This error should only occur if constructed manually.' .
                ' Otherwise, it is a bug.',
                $this->name,
            ));
        }
    }

    public static function fromReflection(ReflectionParameter $parameter): self
    {
        $type = $parameter->getType() ?? throw new RuntimeException(sprintf(
            'Argument "%s" cannot be supported without a typehint',
            $parameter->name,
        ));

        $description = (current($parameter
            ->getAttributes(Attribute\Doc::class)) ?: null)
            ?->newInstance()
            ?->description;

        $defaultPathAttribute = (current($parameter
            ->getAttributes(Attribute\DefaultPath::class)) ?: null)
            ?->newInstance();

        $ignoreAttribute = (current($parameter
            ->getAttributes(Attribute\Ignore::class)) ?: null)
            ?->newInstance();

        $defaultAddressAttribute = (current($parameter
            ->getAttributes(Attribute\DefaultAddress::class)) ?: null)
            ?->newInstance();
        if ($defaultAddressAttribute !== null) {
            self::validateDefaultAddress($parameter, $defaultPathAttribute !== null);
        }

        $argument = new self(
            name: $parameter->name,
            description: $description ?? '',
            type: self::getType($parameter),
            default: self::getDefault($parameter),
            defaultPath: $defaultPathAttribute?->path,
            ignore: $ignoreAttribute?->ignore,
            deprecated: (current($parameter
                ->getAttributes(Attribute\Deprecated::class)) ?: null)
                ?->newInstance()
                ?->reason,
            defaultAddress: $defaultAddressAttribute?->address,
        );

        if ($argument->deprecated === null || !$argument->isRequired()) {
            return $argument;
        }

        // A promoted property hands its attributes to its parameter too: on a field, it deprecates the field alone.
        if (self::promotesField($parameter)) {
            return new self(
                $argument->name,
                $argument->description,
                $argument->type,
                $argument->default,
                $argument->defaultPath,
                $argument->ignore,
                defaultAddress: $argument->defaultAddress,
            );
        }

        throw Invalid::deprecatesRequired(
            $parameter->getDeclaringFunction()->getName(),
            $parameter->getName(),
        );
    }

    public function isRequired(): bool
    {
        return $this->default === null
            && $this->defaultPath === null
            && $this->defaultAddress === null;
    }

    /** The engine refuses these too, but only when it loads the module. */
    private static function validateDefaultAddress(ReflectionParameter $parameter, bool $hasDefaultPath): void
    {
        $method = $parameter->getDeclaringFunction()->getName();
        $type = $parameter->getType();
        if (!$type instanceof ReflectionNamedType || $type->getName() !== Container::class) {
            throw Invalid::defaultAddressType($method, $parameter->name, (string) $type);
        }
        if ($hasDefaultPath) {
            throw Invalid::defaultAddressAndPath($method, $parameter->name);
        }
    }

    /** Whether the parameter promotes a property that DaggerObject registers as a field. */
    private static function promotesField(ReflectionParameter $parameter): bool
    {
        $class = $parameter->getDeclaringClass();
        if ($class === null || !$parameter->isPromoted()) {
            return false;
        }

        $property = $class->getProperty($parameter->name);

        return $property->isPublic() && $property->getAttributes(Attribute\DaggerFunction::class) !== [];
    }

    private static function getType(ReflectionParameter $parameter): ListOfType | Type
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType) {
            throw new UnsupportedType(
                'The PHP SDK only supports named types and nullable named types',
            );
        }

        if ($type->getName() === 'array') {
            $attribute = (current($parameter
                ->getAttributes(Attribute\ListOfType::class)) ?: null)
                ?->newInstance()
                ?? throw MissingAttribute::listOfType(
                    $parameter->getDeclaringFunction()->getName(),
                    $parameter->getName(),
                );

            return ListOfType::fromReflection($type, $attribute);
        }

        return Type::fromReflection($type);
    }

    private static function getDefault(ReflectionParameter $parameter): ?Json
    {
        if ($parameter->isDefaultValueAvailable()) {
            return new Json(json_encode(
                self::toSerialisableDefault($parameter->getDefaultValue()),
            ));
        }

        if ($parameter->allowsNull()) {
            return new Json(json_encode(null));
        }

        return null;
    }

    /**
     * Dagger identifies an enum member by its case name, so enums must be
     * unwrapped wherever they occur - a list default holds them one level
     * down, and a pure enum has no JSON representation at all.
     */
    private static function toSerialisableDefault(mixed $default): mixed
    {
        return match (true) {
            $default instanceof IdAble => (string) $default->id(),
            $default instanceof \UnitEnum => $default->name,
            is_array($default) => array_map(
                self::toSerialisableDefault(...),
                $default,
            ),
            default => $default,
        };
    }
}
