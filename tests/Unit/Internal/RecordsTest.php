<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit\Internal;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use EugeneErg\Dialogs\Attributes\Items;
use EugeneErg\Dialogs\Exceptions\DataException;
use EugeneErg\Dialogs\Internal\Records;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

use function is_array;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;

/**
 * @internal
 */
final class RecordsTest extends TestCase
{
    #[Test]
    public function anObjectComesBackTheSame(): void
    {
        $order = new Order(
            text: "\u{44F} '\"\\ </b>",
            number: 7,
            price: 10.0,
            note: null,
            size: Size::Big,
            at: new DateTimeImmutable('2026-10-25 02:30:00.123456 Europe/Berlin'),
            address: new Address('Paris'),
            lines: [new Line('a', 1), new Line('b', 2)],
            sizes: [Size::Small, Size::Big],
            tags: ['x' => ['y' => [1, null, true]], 'empty' => []],
        );
        $copy = $this->copy($order);

        $this->assertEquals($order, $copy);
        $this->assertSame(10.0, $copy->price);
        $this->assertSame('Europe/Berlin', $copy->at->getTimezone()->getName());
        $this->assertEquals($order->at->modify('+1 month'), $copy->at->modify('+1 month'));
    }

    #[Test]
    public function bothTwoThirtiesOfTheChangeOfClocksDiffer(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');

        foreach (['2026-10-25T00:30:00Z', '2026-10-25T01:30:00Z'] as $moment) {
            $at = (new DateTimeImmutable($moment))->setTimezone($zone);
            $this->assertSame($at->getTimestamp(), $this->copy(new Moment($at))->at->getTimestamp());
        }
    }

    #[Test]
    public function aFieldAddedLaterTakesItsDefault(): void
    {
        $this->assertEquals(new Line('a', 1), Records::make(Line::class, ['name' => 'a', 'removed' => 5]));
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('provideDataThatDoesNotSuitIsAnErrorCases')]
    public function dataThatDoesNotSuitIsAnError(string $class, array $data): void
    {
        $this->expectException(DataException::class);
        Records::make($class, $data);
    }

    /**
     * @return iterable<string, array{class-string, array<string, mixed>}>
     */
    public static function provideDataThatDoesNotSuitIsAnErrorCases(): iterable
    {
        yield 'no field' => [Line::class, []];

        yield 'another type' => [Line::class, ['name' => ['a']]];

        yield 'a null' => [Line::class, ['name' => null]];

        yield 'a case that is no more' => [Sized::class, ['size' => '50']];

        yield 'no time' => [Moment::class, ['at' => 'yesterday']];
    }

    #[Test]
    #[DataProvider('provideWhatWouldBeLostIsAProblemCases')]
    public function whatWouldBeLostIsAProblem(string $class, string $problem): void
    {
        $this->assertStringContainsString($problem, implode("\n", Records::problems($class)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideWhatWouldBeLostIsAProblemCases(): iterable
    {
        yield 'a class of PHP' => [WithObject::class, '$object: stdClass cannot be stored'];

        yield 'an interface' => [WithInterface::class, '$at: DateTimeInterface cannot be stored'];

        yield 'no type' => [WithMixed::class, '$value'];

        yield 'a field aside' => [WithField::class, '$count is not in the constructor'];

        yield 'an argument that is not kept' => [WithArgument::class, '$name has no property'];

        yield 'deep inside' => [WithNested::class, '$object: stdClass cannot be stored'];

        yield 'in a list' => [WithItems::class, '$object: stdClass cannot be stored'];
    }

    #[Test]
    public function anObjectInAPlainListIsAnError(): void
    {
        $this->expectException(DataException::class);
        $this->expectExceptionMessage('say it by the attribute Items');
        Records::dump(new WithList([new Line('a')]));
    }

    #[Test]
    public function aChildIsNotTakenForItsParent(): void
    {
        $this->expectException(DataException::class);
        $this->expectExceptionMessage('would come back as its parent');
        Records::dump(new WithParent(new Child()));
    }

    #[Test]
    public function aClassMayHoldItself(): void
    {
        $this->assertSame([], Records::problems(Tree::class));
        $tree = new Tree(1, new Tree(2));
        $this->assertEquals($tree, $this->copy($tree));
    }

    /**
     * @template T of object
     *
     * @param T $object
     *
     * @return T
     */
    private function copy(object $object): object
    {
        $this->assertSame([], Records::problems($object::class));
        $data = json_decode(
            json_encode(Records::dump($object), JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        return Records::make($object::class, is_array($data) ? $data : []);
    }
}

final readonly class Order
{
    /**
     * @param list<Line> $lines
     * @param list<Size> $sizes
     * @param array<string, mixed> $tags
     */
    public function __construct(
        public string $text,
        public int $number,
        public float $price,
        public string|null $note,
        public Size $size,
        public DateTimeImmutable $at,
        public Address $address,
        #[Items(Line::class)]
        public array $lines,
        #[Items(Size::class)]
        public array $sizes,
        public array $tags,
    ) {
    }
}

final readonly class Address
{
    public function __construct(private string $city)
    {
    }

    public function city(): string
    {
        return $this->city;
    }
}

final readonly class Line
{
    public function __construct(public string $name, public int $count = 1)
    {
    }
}

final readonly class Sized
{
    public function __construct(public Size $size)
    {
    }
}

final readonly class Moment
{
    public function __construct(public DateTimeImmutable $at)
    {
    }
}

final readonly class Tree
{
    public function __construct(public int $value, public self|null $child = null)
    {
    }
}

readonly class ParentClass
{
}

final readonly class Child extends ParentClass
{
}

final readonly class WithParent
{
    public function __construct(public ParentClass $value)
    {
    }
}

final readonly class WithObject
{
    public function __construct(public stdClass $object)
    {
    }
}

final readonly class WithInterface
{
    public function __construct(public DateTimeInterface $at)
    {
    }
}

final readonly class WithMixed
{
    public function __construct(public mixed $value)
    {
    }
}

final class WithField
{
    public int $count = 0;
}

final readonly class WithArgument
{
    public string $upper;

    public function __construct(string $name)
    {
        $this->upper = strtoupper($name);
    }
}

final readonly class WithNested
{
    public function __construct(public WithObject $nested)
    {
    }
}

final readonly class WithItems
{
    /**
     * @param list<WithObject> $items
     */
    public function __construct(#[Items(WithObject::class)] public array $items)
    {
    }
}

final readonly class WithList
{
    /**
     * @param list<mixed> $items
     */
    public function __construct(public array $items)
    {
    }
}
