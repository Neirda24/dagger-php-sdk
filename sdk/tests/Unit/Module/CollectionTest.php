<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Module;

use Dagger\Attribute\Check;
use Dagger\Attribute\Collection;
use Dagger\Attribute\DaggerFunction as DaggerFunctionAttribute;
use Dagger\Attribute\DaggerObject as DaggerObjectAttribute;
use Dagger\Attribute\Delta;
use Dagger\Attribute\Get;
use Dagger\Attribute\Keys;
use Dagger\Attribute\ListOfType as ListOfTypeAttribute;
use Dagger\Changeset;
use Dagger\CollectionDelta;
use Dagger\Container;
use Dagger\Exception\RegistrationError\Invalid;
use Dagger\Exception\RegistrationError\MissingAttribute;
use Dagger\Json;
use Dagger\Module\CollectionBase;
use Dagger\Module\Description;
use Dagger\ValueObject\Argument;
use Dagger\ValueObject\DaggerField;
use Dagger\ValueObject\DaggerFunction;
use Dagger\ValueObject\DaggerObject;
use Dagger\ValueObject\ListOfType;
use Dagger\ValueObject\Type;
use Dagger\Workspace;
use DaggerModule\Helper;
use DaggerModule\Mode;
use DaggerModule\Package;
use DaggerModule\Packages;
use DaggerModule\Shape;
use DaggerModule\Tags;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[Group('unit')]
#[CoversClass(DaggerObject::class)]
#[CoversClass(DaggerFunction::class)]
#[CoversClass(Invalid::class)]
#[CoversClass(MissingAttribute::class)]
#[CoversClass(Description::class)]
class CollectionTest extends TestCase
{
    private const NAME = Packages::class;

    private static function keys(
        string $name = 'keys',
        ListOfType|Type|null $type = null,
        bool $marked = false,
    ): DaggerField {
        return new DaggerField($name, null, $type ?? new ListOfType(new Type('string')), collectionKeys: $marked);
    }

    private static function get(
        string $name = 'get',
        ?array $arguments = null,
        ListOfType|Type|null $returns = null,
        bool $marked = false,
    ): DaggerFunction {
        return new DaggerFunction(
            $name,
            null,
            $arguments ?? [new Argument('name', '', new Type('string'))],
            $returns ?? new Type(Package::class),
            collectionGet: $marked,
        );
    }

    private static function function(string $name): DaggerFunction
    {
        return new DaggerFunction($name, null, [], new Type('string'));
    }

    private static function keyedBy(ListOfType|Type $keys): DaggerObject
    {
        return self::collection([self::keys(type: $keys)], [self::get()]);
    }

    /** @param ?list<Argument> $arguments */
    private static function getting(?array $arguments = null, ListOfType|Type|null $returns = null): DaggerObject
    {
        return self::collection([self::keys()], [self::get(arguments: $arguments, returns: $returns)]);
    }

    /**
     * @param list<DaggerField> $fields
     * @param list<DaggerFunction> $functions
     */
    private static function collection(array $fields, array $functions, string $name = self::NAME): DaggerObject
    {
        return new DaggerObject(name: $name, fields: $fields, functions: $functions, collection: true);
    }

    #[Test]
    public function itAcceptsMembersByTheirDefaultNames(): void
    {
        $delta = new DaggerField('delta', null, new Type(CollectionDelta::class, nullable: true));

        self::assertTrue(self::collection([self::keys(), $delta], [self::get()])->collection);
    }

    #[Test]
    public function itAcceptsMarkedMembersOfAnyName(): void
    {
        $delta = new DaggerField('changes', null, new Type(CollectionDelta::class), collectionDelta: true);

        $collection = self::collection(
            [self::keys('names', marked: true), $delta, self::keys('keys')],
            [self::get('find', marked: true), self::function('list2')],
        );

        self::assertTrue($collection->daggerFields['names']->collectionKeys);
    }

    #[Test, DataProvider('provideKeyTypes')]
    public function itAcceptsKeysOfAnyScalarOrEnum(Type $key): void
    {
        $get = self::get(arguments: [new Argument('key', '', $key)]);

        self::assertTrue(self::collection([self::keys(type: new ListOfType($key))], [$get])->collection);
    }

    /** @return Generator<string, array{Type}> */
    public static function provideKeyTypes(): Generator
    {
        yield 'string' => [new Type('string')];
        yield 'int' => [new Type('int')];
        yield 'float' => [new Type('float')];
        yield 'bool' => [new Type('bool')];
        yield 'scalar' => [new Type(\Dagger\Platform::class)];
        yield 'enum' => [new Type(Mode::class)];
    }

    #[Test, DataProvider('provideInvalidCollections')]
    public function itRefusesWhatTheEngineRefuses(\Closure $make, Invalid $expected): void
    {
        self::expectExceptionObject($expected);

        $make();
    }

    /** @return Generator<string, array{\Closure, Invalid}> */
    public static function provideInvalidCollections(): Generator
    {
        $string = new Type('string');

        yield 'marker outside a collection' => [
            static fn() => new DaggerObject(self::NAME, fields: [self::keys('names', marked: true)]),
            Invalid::collectionMember(self::NAME, 'names', 'Keys'),
        ];
        yield 'get marker outside a collection' => [
            static fn() => new DaggerObject(self::NAME, functions: [self::get(marked: true)]),
            Invalid::collectionMember(self::NAME, 'get', 'Get'),
        ];
        yield 'interface' => [
            static fn() => self::collection([self::keys()], [self::get()], Shape::class),
            Invalid::collectionInterface(Shape::class),
        ];
        yield 'two keys' => [
            static fn() => self::collection(
                [self::keys('a', marked: true), self::keys('b', marked: true)],
                [self::get()],
            ),
            Invalid::collectionMembers(self::NAME, 'keys', ['a', 'b']),
        ];
        yield 'two get functions' => [
            static fn() => self::collection(
                [self::keys()],
                [self::get('a', marked: true), self::get('b', marked: true)],
            ),
            Invalid::collectionMembers(self::NAME, 'get', ['a', 'b']),
        ];
        yield 'no keys' => [
            static fn() => self::collection([self::keys('names')], [self::get()]),
            Invalid::collectionMissing(self::NAME, 'keys', 'Expose a property named keys, or mark one #[Keys]'),
        ];
        yield 'no get' => [
            static fn() => self::collection([self::keys()], [self::function('find')]),
            Invalid::collectionMissing(self::NAME, 'get', 'Expose a function named get, or mark one #[Get]'),
        ];
        yield 'keys that are not a list' => [
            static fn() => self::keyedBy($string),
            Invalid::collectionKeys(self::NAME, 'keys'),
        ];
        yield 'nullable keys' => [
            static fn() => self::keyedBy(new ListOfType($string, true)),
            Invalid::collectionKeys(self::NAME, 'keys'),
        ];
        yield 'nullable key' => [
            static fn() => self::keyedBy(new ListOfType(new Type('string', true))),
            Invalid::collectionKeys(self::NAME, 'keys'),
        ];
        yield 'object keys' => [
            static fn() => self::keyedBy(new ListOfType(new Type(Container::class))),
            Invalid::collectionKeys(self::NAME, 'keys'),
        ];
        yield 'list keys' => [
            static fn() => self::keyedBy(new ListOfType(new ListOfType($string))),
            Invalid::collectionKeys(self::NAME, 'keys'),
        ];
        yield 'get without an argument' => [
            static fn() => self::getting([]),
            Invalid::collectionGet(self::NAME, 'get', 'takes 0 arguments'),
        ];
        yield 'get with two arguments' => [
            static fn() => self::getting([new Argument('a', '', $string), new Argument('b', '', $string)]),
            Invalid::collectionGet(self::NAME, 'get', 'takes 2 arguments'),
        ];
        yield 'get of another key type' => [
            static fn() => self::getting([new Argument('n', '', new Type('int'))]),
            Invalid::collectionGet(self::NAME, 'get', "takes 'int', and the keys are 'string'"),
        ];
        yield 'get of a nullable key' => [
            static fn() => self::getting([new Argument('n', '', new Type('string', true))]),
            Invalid::collectionGet(self::NAME, 'get', "takes '?string', and the keys are 'string'"),
        ];
        yield 'get of a list' => [
            static fn() => self::getting([new Argument('n', '', new ListOfType($string))]),
            Invalid::collectionGet(self::NAME, 'get', "takes 'array', and the keys are 'string'"),
        ];
        yield 'get returning null' => [
            static fn() => self::getting(returns: new Type(Package::class, true)),
            Invalid::collectionGet(self::NAME, 'get', "returns '?DaggerModule\\Package'"),
        ];
        yield 'get returning a string' => [
            static fn() => self::getting(returns: $string),
            Invalid::collectionGet(self::NAME, 'get', "returns 'string'"),
        ];
        yield 'get returning a list' => [
            static fn() => self::getting(returns: new ListOfType(new Type(Package::class))),
            Invalid::collectionGet(self::NAME, 'get', "returns 'array'"),
        ];
        yield 'get returning an interface' => [
            static fn() => self::getting(returns: new Type(Shape::class)),
            Invalid::collectionGet(self::NAME, 'get', "returns 'DaggerModule\\Shape'"),
        ];
        yield 'delta of another type' => [
            static fn() => self::collection(
                [self::keys(), new DaggerField('changes', null, $string, collectionDelta: true)],
                [self::get()],
            ),
            Invalid::collectionDelta(self::NAME, 'changes', 'string'),
        ];
        yield 'unmarked delta of another type' => [
            static fn() => self::collection([self::keys(), new DaggerField('delta', null, $string)], [self::get()]),
            Invalid::collectionDelta(self::NAME, 'delta', 'string'),
        ];
        yield 'two deltas' => [
            static fn() => self::collection(
                [
                    self::keys(),
                    new DaggerField('a', null, new Type(CollectionDelta::class), collectionDelta: true),
                    new DaggerField('b', null, new Type(CollectionDelta::class), collectionDelta: true),
                ],
                [self::get()],
            ),
            Invalid::collectionMembers(self::NAME, 'delta', ['a', 'b']),
        ];
        foreach (['keys', 'list', 'subset', 'List', 'Subset'] as $operation) {
            yield "function named $operation" => [
                static fn() => self::collection(
                    [self::keys('names', marked: true)],
                    [self::get(), self::function($operation)],
                ),
                Invalid::collectionOperation(self::NAME, $operation),
            ];
        }
        yield 'function named get beside the get member' => [
            static fn() => self::collection([self::keys()], [self::get('find', marked: true), self::function('get')]),
            Invalid::collectionOperation(self::NAME, 'get'),
        ];
    }

    #[Test]
    public function itRefusesAMarkerOnTheWrongKindOfMember(): void
    {
        $class = new #[DaggerObjectAttribute, Collection] class () {
            /** @var list<string> */
            #[DaggerFunctionAttribute, ListOfTypeAttribute('string')]
            public array $keys = [];

            // @phpstan-ignore attribute.target (the SDK refuses it, as PHP does not until newInstance)
            #[DaggerFunctionAttribute, Keys]
            public function get(string $key): Package
            {
                return new Package($key);
            }
        };
        $rule = 'A collection keys member must be a stored property';

        self::expectExceptionObject(Invalid::collectionMemberKind($class::class, 'get', 'method', 'Keys', $rule));

        DaggerObject::fromReflection(new ReflectionClass($class));
    }

    #[Test]
    public function itRefusesAGetMarkerOnAProperty(): void
    {
        $class = new #[DaggerObjectAttribute, Collection] class () {
            // @phpstan-ignore attribute.target (the SDK refuses it, as PHP does not until newInstance)
            #[DaggerFunctionAttribute, Get]
            public string $find = '';
        };

        $rule = 'A collection get member must be a function';

        self::expectExceptionObject(Invalid::collectionMemberKind($class::class, 'find', 'property', 'Get', $rule));

        DaggerObject::fromReflection(new ReflectionClass($class));
    }

    #[Test]
    public function itRequiresAMarkedGetFunctionToBeExposed(): void
    {
        $class = new #[DaggerObjectAttribute, Collection] class () {
            #[Get]
            public function find(string $key): Package
            {
                return new Package($key);
            }
        };

        self::expectExceptionObject(MissingAttribute::collectionMember('find', Get::class));

        DaggerObject::fromReflection(new ReflectionClass($class));
    }

    #[Test]
    public function itExposesMarkedPropertiesWithoutAnotherAttribute(): void
    {
        $class = new #[DaggerObjectAttribute, Collection] class () {
            use CollectionBase;

            /** @var list<string> */
            #[Keys, ListOfTypeAttribute('string')]
            public array $names = [];

            #[Delta]
            public ?CollectionDelta $changes = null;

            #[DaggerFunctionAttribute]
            public function get(string $key): Package
            {
                return new Package($key);
            }
        };

        self::assertSame(
            ['names', 'changes'],
            array_keys(DaggerObject::fromReflection(new ReflectionClass($class))->daggerFields),
        );
    }

    #[Test]
    public function itRefusesACollectionWithoutTheTraitThatKeepsItsBase(): void
    {
        $class = new #[DaggerObjectAttribute, Collection] class () {
        };

        self::expectExceptionObject(Invalid::collectionBase($class::class));

        DaggerObject::fromReflection(new ReflectionClass($class));
    }

    #[Test]
    public function itAcceptsACollectionWhoseParentKeepsItsBase(): void
    {
        $class = new #[DaggerObjectAttribute, Collection] class () extends Packages {
        };

        self::assertTrue(DaggerObject::fromReflection(new ReflectionClass($class))->collection);
    }

    #[Test]
    public function itReadsACollectionFromItsAttributes(): void
    {
        $class = new #[DaggerObjectAttribute, Collection] class () {
            use CollectionBase;

            /** @var list<string> */
            #[DaggerFunctionAttribute, ListOfTypeAttribute('string')]
            public array $keys = [];

            #[DaggerFunctionAttribute, Get]
            public function find(string $key): Package
            {
                return new Package($key);
            }

            #[DaggerFunctionAttribute, Check]
            public function lint(Packages $packages): void
            {
            }
        };

        $collection = DaggerObject::fromReflection(new ReflectionClass($class));

        self::assertTrue($collection->collection);
        self::assertTrue($collection->daggerFunctions['find']->collectionGet);
    }

    #[Test]
    public function itLetsACheckRequireItsEnclosingCollection(): void
    {
        $check = new DaggerFunction(
            'verify',
            null,
            [new Argument('packages', '', new Type(Packages::class))],
            new Type('void'),
            withCheck: true,
        );

        self::assertTrue($check->withCheck);
    }

    #[Test, DataProvider('provideRefusedRequirements')]
    public function itRefusesOtherRequirements(string $role, Type $argument, Type $returns, Invalid $expected): void
    {
        self::expectExceptionObject($expected);

        new DaggerFunction('f', null, [new Argument('a', '', $argument)], $returns, ...[$role => true]);
    }

    /** @return Generator<string, array{string, Type, Type, Invalid}> */
    public static function provideRefusedRequirements(): Generator
    {
        yield 'a check that requires an object that is not a collection' => [
            'withCheck',
            new Type(Helper::class),
            new Type('void'),
            Invalid::requires('f', 'a check', 'a', 'Checks may only require a Workspace or an enclosing collection'),
        ];
        yield 'a generator that requires a collection' => [
            'withGenerator',
            new Type(Packages::class),
            new Type(Changeset::class),
            Invalid::requires('f', 'a generator', 'a', 'Generators may only require a Workspace'),
        ];
    }

    /** @param list<DaggerFunction> $functions */
    private static function object(string $name, array $functions = [], array $fields = []): DaggerObject
    {
        return new DaggerObject(name: $name, fields: $fields, functions: $functions);
    }

    private static function check(bool $optional = false): DaggerFunction
    {
        $default = $optional ? new Json('null') : null;
        $packages = new Argument('packages', '', new Type(Packages::class, $optional), $default);

        return new DaggerFunction('verify', null, [$packages], new Type('void'), withCheck: true);
    }

    /** @param list<Argument> $arguments */
    private static function returning(string $class, array $arguments = [], bool $nullable = false): DaggerFunction
    {
        return new DaggerFunction('next', null, $arguments, new Type($class, $nullable));
    }

    /** @param list<DaggerObject> $objects */
    #[Test, DataProvider('provideEnclosedChecks')]
    public function itAcceptsACheckThatItsCollectionEncloses(array $objects): void
    {
        self::assertCount(count($objects), (new Description($objects))->objects);
    }

    /** @return Generator<string, array{list<DaggerObject>}> */
    public static function provideEnclosedChecks(): Generator
    {
        $packages = self::collection([self::keys()], [self::get()]);
        $check = [self::check()];

        yield 'on an item' => [[$packages, self::object(Package::class, $check)]];
        yield 'on the collection itself' => [[
            self::collection([self::keys()], [self::get(), self::check()]),
            self::object(Package::class),
        ]];
        yield 'on an object that a function of the item returns' => [[
            $packages,
            self::object(Package::class, [self::returning(Helper::class)]),
            self::object(Helper::class, $check),
        ]];
        yield 'on an object that a function with a workspace returns' => [[
            $packages,
            self::object(Package::class, [
                self::returning(Helper::class, [new Argument('ws', '', new Type(Workspace::class))]),
            ]),
            self::object(Helper::class, $check),
        ]];
        yield 'on an object that a field of the item holds' => [[
            $packages,
            self::object(Package::class, fields: [new DaggerField('helper', null, new Type(Helper::class))]),
            self::object(Helper::class, $check),
        ]];
        yield 'on an item of a nested collection' => [[
            $packages,
            self::object(Package::class, [self::returning(Tags::class)]),
            self::collection([self::keys()], [self::get(returns: new Type(Helper::class))], Tags::class),
            self::object(Helper::class, $check),
        ]];
        yield 'that does not require it' => [[$packages, self::object(Helper::class, [self::check(optional: true)])]];
    }

    /** @param list<DaggerObject> $objects */
    #[Test, DataProvider('provideStrayChecks')]
    public function itRefusesACheckThatItsCollectionNeverEncloses(array $objects): void
    {
        self::expectExceptionObject(
            Invalid::checkOutsideCollection(Helper::class, 'verify', 'packages', Packages::class),
        );

        new Description($objects);
    }

    /** @return Generator<string, array{list<DaggerObject>}> */
    public static function provideStrayChecks(): Generator
    {
        $packages = self::collection([self::keys()], [self::get()]);
        $helper = self::object(Helper::class, [self::check()]);

        yield 'on an unrelated object' => [[$packages, self::object(Package::class), $helper]];
        yield 'on an object that leads to the collection' => [[
            $packages,
            self::object(Package::class),
            self::object(Helper::class, [self::check(), self::returning(Packages::class)]),
        ]];
        yield 'on an object behind a function that needs an argument' => [[
            $packages,
            self::object(Package::class, [
                self::returning(Helper::class, [new Argument('name', '', new Type('string'))]),
            ]),
            $helper,
        ]];
        yield 'on an object behind a nullable function' => [[
            $packages,
            self::object(Package::class, [self::returning(Helper::class, nullable: true)]),
            $helper,
        ]];
        yield 'on an object behind a field of the collection' => [[
            self::collection(
                [self::keys(), new DaggerField('helper', null, new Type(Helper::class))],
                [self::get()],
            ),
            self::object(Package::class),
            $helper,
        ]];
    }
}
