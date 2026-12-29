<?php

declare(strict_types=1);

namespace Dagger\Module;

use Dagger\Attribute\DaggerFunction;
use Dagger\Attribute\DefaultPath;
use Dagger\Attribute\Ignore;
use Dagger\Exception\RegistrationError;
use Dagger\Exception\RegistrationError\Invalid;
use Dagger\ValueObject;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use Roave\BetterReflection\Reflection\ReflectionClass as SourceReflectionClass;

/** Refuses, at generation only, every signature that Dagger can't register or would read differently from PHP. */
final readonly class SignatureCheck
{
    /**
     * @param array<ReflectionClass<object>> $classes
     * @throws RegistrationError
     */
    public static function check(array $classes): void
    {
        // The directory walk that finds the classes has no defined order.
        usort($classes, static fn($a, $b) => strcmp($a->name, $b->name));

        $refusals = [];
        foreach ($classes as $class) {
            if (!$class->isEnum()) {
                array_push($refusals, ...self::refusals($class));
            }
        }

        // Classes that inherit the same method share its errors.
        $messages = array_unique(array_map(static fn($refusal) => $refusal->getMessage(), $refusals));
        if ($messages !== []) {
            throw Invalid::module(array_values($messages));
        }
    }

    /**
     * @param ReflectionClass<object> $class
     * @return list<RegistrationError>
     */
    private static function refusals(ReflectionClass $class): array
    {
        $refusals = [];
        foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->getAttributes(DaggerFunction::class) !== []) {
                $refusals[] = self::readingError($property);
            }
        }

        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getAttributes(DaggerFunction::class) === []) {
                continue;
            }
            $refusals[] = self::readingError($method);
            foreach ($method->getParameters() as $parameter) {
                $refusals[] = self::nullableError($parameter, $method);
                $refusals[] = self::variadicError($parameter, DefaultPath::class);
                $refusals[] = self::variadicError($parameter, Ignore::class);
            }
        }

        return array_values(array_filter($refusals));
    }

    /** Only the first error: the rules of a role depend on the arguments and the return type. */
    private static function readingError(ReflectionMethod|ReflectionProperty $member): ?RegistrationError
    {
        try {
            $member instanceof ReflectionMethod
                ? ValueObject\DaggerFunction::fromReflection($member)
                : ValueObject\DaggerField::fromReflection($member);
        } catch (RegistrationError $error) {
            return Invalid::in($member, $error);
        }

        return null;
    }

    private static function nullableError(ReflectionParameter $parameter, ReflectionMethod $method): ?RegistrationError
    {
        if (!$parameter->allowsNull()) {
            return null;
        }

        if ($parameter->isVariadic()) {
            return Invalid::nullableVariadic($parameter);
        }

        if ($parameter->isOptional() || $parameter->getAttributes(DefaultPath::class) !== []) {
            return null;
        }

        return self::declaresDefault($parameter, $method)
            ? Invalid::ignoredDefault($parameter)
            : Invalid::nullableWithoutDefault($parameter);
    }

    /**
     * The engine accepts these attributes on a single object only, and refuses a list when it loads the module.
     *
     * @param class-string $attribute
     */
    private static function variadicError(ReflectionParameter $parameter, string $attribute): ?RegistrationError
    {
        return $parameter->isVariadic() && $parameter->getAttributes($attribute) !== []
            ? Invalid::variadicWithAttribute($parameter, $attribute)
            : null;
    }

    /** PHP's own reflection hides a default value written before a required parameter. */
    private static function declaresDefault(ReflectionParameter $parameter, ReflectionMethod $method): bool
    {
        return SourceReflectionClass::createFromName($method->class)
            ->getMethod($method->name)
            ?->getParameter($parameter->name)
            ?->isDefaultValueAvailable() === true;
    }
}
