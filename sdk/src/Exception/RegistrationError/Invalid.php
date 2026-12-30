<?php

declare(strict_types=1);

namespace Dagger\Exception\RegistrationError;

use Dagger\Exception\RegistrationError;

final class Invalid extends \RuntimeException implements RegistrationError
{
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

    public static function blankDefaultAddress(string $methodName, string $argName): self
    {
        return new self(<<<TEXT
            '$methodName' takes '$argName' with a blank default address.
            A default address must name an image, such as 'alpine:3.20'.
            TEXT);
    }

    public static function defaultAddressType(string $methodName, string $argName, string $type): self
    {
        return new self(<<<TEXT
            '$methodName' takes '$argName' with a default address, but '$argName' is '$type'.
            A default address applies only to a Container.
            TEXT);
    }

    public static function defaultAddressAndPath(string $methodName, string $argName): self
    {
        return new self(<<<TEXT
            '$methodName' takes '$argName' with a default address and a default path.
            An argument may have only one default.
            TEXT);
    }

    public static function agentTakesOneBase(string $methodName): self
    {
        return new self(<<<TEXT
            '$methodName' is labeled as an agent, but does not require exactly one LLM.
            Agents must require one non-null LLM, the base they extend, and take no other LLM.
            TEXT);
    }

    public static function deprecatesRequired(string $methodName, string $argName): self
    {
        return new self(<<<TEXT
            '$methodName' deprecates '$argName', which is required.
            Only an optional argument can be deprecated: one with a default value,
            a nullable type, #[DefaultPath] or #[DefaultAddress].
            To deprecate the field of a promoted property alone, declare the property outside the constructor.
            TEXT);
    }

    public static function cannotBeDeprecated(string $name, string $kind, string $instead): self
    {
        return new self(<<<TEXT
            '$name' is deprecated, but the engine cannot deprecate $kind.
            Deprecate $instead instead.
            TEXT);
    }

    public static function cachePolicy(string $methodName, string $policy): self
    {
        return new self(<<<TEXT
            '$methodName' cannot have the cache policy '$policy'.
            A cache policy is never, session, or a duration of at least 1s in whole hours,
            minutes and seconds, such as 30s, 1h30m or 24h.
            TEXT);
    }

    public static function checkOutsideCollection(
        string $className,
        string $methodName,
        string $argName,
        string $collection,
    ): self {
        return new self(<<<TEXT
            '$methodName' of $className is labeled as a check, but requires '$argName',
            a $collection, which never encloses $className.
            The engine would leave the check out of dagger check without an error.
            It passes a check the collection whose items lead to its object, at any depth, through
            fields and functions that are not nullable and that need no argument.
            TEXT);
    }

    public static function collectionBase(string $className): self
    {
        $trait = \Dagger\Module\CollectionBase::class;

        return new self(<<<TEXT
            $className is marked #[Collection], but does not use the trait $trait.
            Without it, a copy of the collection would lose the one it derives from, and with it its delta.
            Add 'use \\$trait;' to the class.
            TEXT);
    }

    public static function collectionMember(string $className, string $memberName, string $marker): self
    {
        return new self(<<<TEXT
            '$memberName' is marked #[$marker], but $className is not marked #[Collection].
            Only a collection has keys, get and delta members.
            TEXT);
    }

    public static function collectionMemberKind(
        string $className,
        string $memberName,
        string $kind,
        string $marker,
        string $rule,
    ): self {
        return new self(<<<TEXT
            '$memberName' of $className is a $kind, but is marked #[$marker].
            $rule.
            TEXT);
    }

    public static function collectionInterface(string $className): self
    {
        return new self(<<<TEXT
            $className is marked #[Collection], but is an interface.
            Only an object can be a collection.
            TEXT);
    }

    /** @param list<string> $memberNames */
    public static function collectionMembers(string $className, string $role, array $memberNames): self
    {
        $names = "'" . implode("', '", $memberNames) . "'";

        return new self(<<<TEXT
            $className has more than one $role member: $names.
            A collection has one keys member, one get member and at most one delta member.
            TEXT);
    }

    public static function collectionMissing(string $className, string $role, string $rule): self
    {
        return new self(<<<TEXT
            $className is marked #[Collection], but has no $role member.
            $rule.
            TEXT);
    }

    public static function collectionKeys(string $className, string $fieldName): self
    {
        return new self(<<<TEXT
            The keys '$fieldName' of $className are not a non-null list of non-null keys.
            Collection keys must be a non-null array of strings, ints, floats, bools, scalars or enum cases.
            TEXT);
    }

    public static function collectionGet(string $className, string $methodName, string $problem): self
    {
        return new self(<<<TEXT
            '$methodName' is the get function of $className, but $problem.
            A get function takes one non-null argument of the key type and returns a non-null object.
            TEXT);
    }

    public static function collectionDelta(string $className, string $fieldName, string $type): self
    {
        return new self(<<<TEXT
            The delta '$fieldName' of $className is a $type.
            A collection delta must be a Dagger\CollectionDelta.
            TEXT);
    }

    public static function collectionOperation(string $className, string $functionName): self
    {
        return new self(<<<TEXT
            '$functionName' of $className has the name of a collection operation.
            The engine gives every collection keys, list, get and subset: rename the function.
            TEXT);
    }
}
