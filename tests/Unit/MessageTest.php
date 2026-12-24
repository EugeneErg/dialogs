<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use EugeneErg\Dialogs\Contracts\LabelInterface;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class MessageTest extends TestCase
{
    #[Test]
    public function answersKeepTheirOrderAndOrigin(): void
    {
        $message = Message::text('?')->choices(...Size::cases())->choices(new Option('no', 'Nothing'));

        $this->assertEquals(
            [new Option('30', '30 cm', Size::class), new Option('40', '40 cm', Size::class), new Option('no', 'Nothing')],
            $message->options,
        );
    }

    #[Test]
    public function twoAnswersCannotLookTheSame(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Message::text('?')->choices(new Option('1', 'Yes'))->choices(new Option('2', ' yes '));
    }

    #[Test]
    public function anAnswerMustBeStorable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Message::text('?')->choices(new class() implements LabelInterface {
            public function label(): string
            {
                return 'Yes';
            }
        });
    }

    #[Test]
    public function aMessageIsNeverEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Message::text(' ');
    }

    #[Test]
    public function aLabelIsNeverEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Option('1', '');
    }
}
