<?php

declare(strict_types=1);

namespace Dagger\ValueObject;

use Dagger\Agent;
use Dagger\Attribute;
use Dagger\Changeset;
use Dagger\Exception\RegistrationError\Invalid;
use Dagger\Exception\RegistrationError\MissingAttribute;
use Dagger\Exception\UnsupportedType;
use Dagger\LLM;
use Dagger\Service;
use Dagger\Workspace;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;

/** @internal Value Object used for methods to expose to Dagger. */
final readonly class DaggerFunction
{
    /** @param Argument[] $arguments */
    public function __construct(
        public string $name,
        public ?string $description,
        public array $arguments,
        public ListOfType|Type $returnType,
        public bool $withCheck = false,
        public bool $withGenerator = false,
        public bool $withUp = false,
        public bool $withAgent = false,
        public ?string $deprecated = null,
        public ?string $cachePolicy = null,
        public bool $collectionGet = false,
    ) {
        if ($this->withCheck) {
            $this->validateRole('a check', 'Checks', 'void', 'void', mayRequireCollection: true);
        }
        if ($this->withGenerator) {
            $this->validateRole('a generator', 'Generators', Changeset::class, 'a non-null Changeset');
        }
        if ($this->withUp) {
            $this->validateRole('up', 'Up functions', Service::class, 'a non-null Service');
        }
        if ($this->withAgent) {
            $this->validateAgent();
        }
        if ($this->cachePolicy !== null) {
            $this->validateCachePolicy($this->cachePolicy);
        }
    }

    public function isConstructor(): bool
    {
        return $this->name === '';
    }

    /**
     * @throws RuntimeException
     * - if missing DaggerFunction Attribute
     * - if any parameter types are unsupported
     * - if the return type is unsupported
     * @throws Invalid if it breaks the rule of its role or deprecates a required argument
     */
    public static function fromReflection(ReflectionMethod $method): self
    {
        if ($method->getAttributes(Attribute\DaggerFunction::class) === []) {
            throw new RuntimeException(sprintf(
                'Method "%s" is not considered a dagger function without the %s attribute',
                $method->getName(),
                Attribute\DaggerFunction::class
            ));
        }

        $description = (current($method
            ->getAttributes(Attribute\Doc::class)) ?: null)
            ?->newInstance()
            ?->description;

        $parameters = array_map(
            fn($p) => Argument::fromReflection($p),
            $method->getParameters(),
        );

        $constructor = $method->isConstructor();

        return new self(
            name: $constructor ? '' : $method->name,
            description: $constructor ? null : $description,
            arguments: $parameters,
            returnType: $constructor ? new Type($method->getDeclaringClass()->name) : self::getReturnType($method),
            withCheck: $method->getAttributes(Attribute\Check::class) !== [],
            withGenerator: $method->getAttributes(Attribute\Generate::class) !== [],
            withUp: $method->getAttributes(Attribute\Up::class) !== [],
            withAgent: $method->getAttributes(Attribute\Agent::class) !== [],
            deprecated: (current($method
                ->getAttributes(Attribute\Deprecated::class)) ?: null)
                ?->newInstance()
                ?->reason,
            cachePolicy: (current($method->getAttributes(Attribute\Cache::class)) ?: null)?->newInstance()->policy,
            collectionGet: $method->getAttributes(Attribute\Get::class) !== [],
        );
    }

    private static function getReturnType(
        ReflectionMethod $method
    ): ListOfType|Type {
        $type = $method->getReturnType() ?? throw new RuntimeException(sprintf(
            'DaggerFunction "%s" cannot be supported without a return type',
            $method->name,
        ));

        if (!($type instanceof ReflectionNamedType)) {
            throw new UnsupportedType(
                'The PHP SDK only supports named types and nullable named types',
            );
        }

        if ($type->getName() === 'array') {
            $attribute = (current($method
                ->getAttributes(Attribute\ReturnsListOfType::class)) ?: null)
                ?->newInstance()
            ?? throw MissingAttribute::returnsListOfType($method->getName());

            return ListOfType::fromReflection($type, $attribute);
        }

        return Type::fromReflection($type);
    }

    private function validateRole(
        string $role,
        string $plural,
        string $returns,
        string $expected,
        bool $mayRequireCollection = false,
    ): void {
        $allowed = $mayRequireCollection ? 'a Workspace or an enclosing collection' : 'a Workspace';
        foreach ($this->arguments as $arg) {
            $type = $arg->type instanceof Type ? $arg->type : null;
            // The engine binds a check's enclosing collection, filtered to the selected items.
            $supplied = Workspace::class === $type?->name || ($mayRequireCollection && $type?->isCollection() === true);
            if ($arg->isRequired() && !$supplied) {
                throw Invalid::requires($this->name, $role, $arg->name, "$plural may only require $allowed");
            }
        }

        $this->validateReturn($role, $plural, $returns, $expected);
    }

    private function validateReturn(
        string $role,
        string $plural,
        string $returns,
        string $expected,
    ): void {
        $returnType = $this->returnType instanceof Type ? $this->returnType->name : 'array';
        if ($returnType !== $returns || $this->returnType->nullable) {
            throw Invalid::returns($this->name, $role, $returnType, "$plural must return $expected");
        }
    }

    private function validateAgent(): void
    {
        $this->validateReturn('an agent', 'Agents', LLM::class, 'a non-null LLM');

        $llms = 0;
        $bases = 0;
        foreach ($this->arguments as $arg) {
            $type = $arg->type instanceof Type ? $arg->type->name : 'array';
            $llms += LLM::class === $type ? 1 : 0;
            if (!$arg->isRequired() || Workspace::class === $type || Agent::class === $type) {
                continue;
            }
            if (LLM::class === $type && ++$bases === 1) {
                continue;
            }
            throw Invalid::requires(
                $this->name,
                'an agent',
                $arg->name,
                'Agents may only require their base LLM, a Workspace or an Agent',
            );
        }

        if ($bases !== 1 || $llms !== 1) {
            throw Invalid::agentTakesOneBase($this->name);
        }
    }

    private function validateCachePolicy(string $policy): void
    {
        if ($policy === 'never' || $policy === 'session') {
            return;
        }

        $seconds = self::durationSeconds($policy) ?? throw Invalid::cachePolicy(
            $this->name,
            $policy,
            'A cache policy is never, session, or a duration such as 30s, 1h30m or 24h',
        );
        if ($seconds !== 0.0 && $seconds < 1) {
            throw Invalid::cachePolicy(
                $this->name,
                $policy,
                'A cache duration must be at least 1s, or 0 to never cache',
            );
        }
    }

    /** The seconds of a duration as Go's time.ParseDuration reads it, or null where it fails. */
    private static function durationSeconds(string $duration): ?float
    {
        $units = [
            'ns' => 1e-9, 'us' => 1e-6, 'µs' => 1e-6, 'μs' => 1e-6, 'ms' => 1e-3, 's' => 1, 'm' => 60, 'h' => 3600,
        ];
        $unit = implode('|', array_keys($units));
        if (preg_match('/^[-+]?(0|((\d+\.?\d*|\.\d+)(' . $unit . '))+)$/D', $duration) !== 1) {
            return null;
        }

        $parts = [];
        preg_match_all('/([\d.]+)(' . $unit . ')/', $duration, $parts, PREG_SET_ORDER);
        $seconds = 0.0;
        foreach ($parts as [, $number, $name]) {
            $seconds += (float) $number * $units[$name];
        }

        // Go counts a duration in int64 nanoseconds.
        if ($seconds * 1e9 > PHP_INT_MAX) {
            return null;
        }

        return $duration[0] === '-' ? -$seconds : $seconds;
    }
}
