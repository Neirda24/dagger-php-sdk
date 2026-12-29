<?php

declare(strict_types=1);

namespace Dagger\Exception\RegistrationError;

use Dagger\Exception\RegistrationError;
use ReflectionClass;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use Roave\BetterReflection\Reflection\ReflectionClass as SourceReflectionClass;

final class Invalid extends \RuntimeException implements RegistrationError
{
    /** @param non-empty-list<string> $refusals */
    public static function module(array $refusals): self
    {
        if (count($refusals) === 1) {
            return new self($refusals[0]);
        }

        $message = 'the module has ' . count($refusals) . ' errors.';
        foreach ($refusals as $i => $refusal) {
            $message .= "\n\n" . ($i + 1) . ") $refusal";
        }

        return new self($message);
    }

    public static function in(ReflectionMethod|ReflectionProperty $member, RegistrationError $error): self
    {
        $where = $member instanceof ReflectionMethod
            ? self::describeFunction($member, $member->class)
            : self::describeProperty($member);

        return new self("$where: {$error->getMessage()}");
    }

    public static function requires(string $methodName, string $role, string $argName, string $rule): self
    {
        return new self(<<<TEXT
            '$methodName' is labeled as $role, but requires '$argName'.
            $rule; every other argument must be optional.
            TEXT);
    }

    public static function returns(string $methodName, string $role, string $returnType, string $rule): self
    {
        return new self(<<<TEXT
            '$methodName' is labeled as $role, but returns '$returnType'.
            $rule.
            TEXT);
    }

    public static function nullableWithoutDefault(ReflectionParameter $parameter): self
    {
        $function = self::describeParameterFunction($parameter);
        $type = $parameter->getType();
        $nonNullable = ltrim((string) $type, '?');

        return new self(<<<TEXT
            $function takes '$type \$$parameter->name' without a default value.
            PHP requires this argument, but Dagger lets the caller omit any argument that accepts null. Choose one:
            - '$type \$$parameter->name = null', after every required argument, if the caller may omit it;
            - '$nonNullable \$$parameter->name' if the caller must give it.
            TEXT);
    }

    public static function ignoredDefault(ReflectionParameter $parameter): self
    {
        $function = self::describeParameterFunction($parameter);

        return new self(<<<TEXT
            $function gives '\$$parameter->name' a default value before a required argument.
            PHP ignores that default value. Move '\$$parameter->name' after every required argument.
            TEXT);
    }

    public static function nullableVariadic(ReflectionParameter $parameter): self
    {
        $function = self::describeParameterFunction($parameter);

        return new self(<<<TEXT
            $function takes the nullable variadic argument '\$$parameter->name'.
            Its '?' allows null values, not a null list. Give it a non-nullable type,
            or take '?array \$$parameter->name = null' with #[ListOfType].
            TEXT);
    }

    /** @param class-string $attribute */
    public static function variadicWithAttribute(ReflectionParameter $parameter, string $attribute): self
    {
        $function = self::describeParameterFunction($parameter);
        $name = (new ReflectionClass($attribute))->getShortName();

        return new self(<<<TEXT
            $function puts #[$name] on the variadic argument '\$$parameter->name'.
            A variadic argument is a list, and Dagger accepts #[$name] on a single value only.
            Remove #[$name], or take '\$$parameter->name' without '...'.
            TEXT);
    }

    public static function agentTakesOneBase(string $methodName): self
    {
        return new self(<<<TEXT
            '$methodName' is labeled as an agent, but does not require exactly one LLM.
            Agents must require one non-null LLM, the base they extend, and take no other LLM.
            TEXT);
    }

    private static function describeParameterFunction(ReflectionParameter $parameter): string
    {
        return self::describeFunction(
            $parameter->getDeclaringFunction(),
            $parameter->getDeclaringClass()?->getName(),
        );
    }

    private static function describeProperty(ReflectionProperty $property): string
    {
        $class = $property->getDeclaringClass();
        $line = SourceReflectionClass::createFromName($class->name)->getProperty($property->name)?->getStartLine();

        return "$class->name::\$$property->name ({$class->getFileName()}:$line)";
    }

    private static function describeFunction(ReflectionFunctionAbstract $function, ?string $class): string
    {
        return "$class::{$function->getName()}() ({$function->getFileName()}:{$function->getStartLine()})";
    }
}
