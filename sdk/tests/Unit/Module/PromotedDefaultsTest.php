<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Module;

use Dagger\Client;
use Dagger\Module\CallDispatcher;
use Dagger\Module\ValueCodec;
use Dagger\Service\Serialisation\SkippedProperties;
use Dagger\Tests\Unit\Module\PromotedDefaults\PlainHolder;
use Dagger\Tests\Unit\Module\PromotedDefaults\Promoted;
use Dagger\Tests\Unit\Module\PromotedDefaults\PromotedChild;
use Dagger\Tests\Unit\Module\PromotedDefaults\PromotedReadonly;
use Dagger\ValueObject\Type;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversClass(ValueCodec::class)]
#[CoversClass(SkippedProperties::class)]
class PromotedDefaultsTest extends TestCase
{
    /** @param class-string $class */
    #[Test, DataProvider('provideStates')]
    public function itRestoresTheStateRatherThanTheDefault(string $class, string $property, mixed $value): void
    {
        $codec = $this->codec();

        $restored = $codec->decode([$property => $value], new Type($class));

        self::assertSame($value, json_decode($codec->encode($restored), true)[$property]);
    }

    /** @return Generator<string, array{class-string, string, mixed}> */
    public static function provideStates(): Generator
    {
        yield 'readonly list' => [Promoted::class, 'list', ['state']];
        yield 'readonly empty list' => [Promoted::class, 'list', []];
        yield 'readonly null list' => [Promoted::class, 'nullableList', null];
        yield 'readonly list without a default' => [Promoted::class, 'required', ['state']];
        yield 'writable list' => [Promoted::class, 'writableList', ['state']];
        yield 'readonly object' => [Promoted::class, 'object', ['label' => 'state', 'modes' => ['Fast']]];
        yield 'readonly scalar' => [Promoted::class, 'scalar', 'state'];
        yield 'inherited readonly list' => [PromotedChild::class, 'list', ['state']];
        yield 'inherited readonly object' => [
            PromotedChild::class,
            'object',
            ['label' => 'state', 'modes' => []],
        ];
        yield 'list of a readonly class' => [PromotedReadonly::class, 'list', ['state']];
    }

    #[Test]
    public function itCallsAFunctionOnTheConstructedObject(): void
    {
        $dispatcher = new CallDispatcher($this->codec(), __NAMESPACE__ . '\\PromotedDefaults');

        $state = $dispatcher->call('Promoted', null, '', '{"required":[],"list":["a","b"]}');

        self::assertSame('"a,b"', $dispatcher->call('Promoted', $state, 'joined', null));
    }

    #[Test]
    public function itCallsAFunctionOnAnObjectConstructedWithoutArguments(): void
    {
        $dispatcher = new CallDispatcher($this->codec(), __NAMESPACE__ . '\\PromotedDefaults');

        $state = $dispatcher->call('PromotedOptional', null, '', null);

        self::assertSame('"private,nested"', $dispatcher->call('PromotedOptional', $state, 'joined', null));
    }

    #[Test]
    public function itAppliesTheDefaultOfAPropertyThatTheStateLacks(): void
    {
        $restored = $this->codec()->decode(['required' => []], new Type(Promoted::class));

        self::assertSame(['default'], $restored->list);
        self::assertSame('default', $restored->object->label);
    }

    #[Test]
    public function itKeepsAPropertyOfAPlainObjectNamedAsADecodedOne(): void
    {
        $restored = $this->codec()->decode(
            ['list' => ['a'], 'plain' => ['list' => 'b']],
            new Type(PlainHolder::class),
        );

        self::assertSame(['a'], $restored->list);
        self::assertSame('b', $restored->plain->list);
    }

    private function codec(): ValueCodec
    {
        return ValueCodec::forClient(self::createStub(Client::class));
    }
}
