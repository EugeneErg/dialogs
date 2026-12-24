<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit\Internal;

use EugeneErg\Dialogs\Channel\Button;
use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Internal\Layout;
use EugeneErg\Dialogs\Message\Attachment;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Message\Span;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function count;
use function strlen;

/**
 * Nothing is cut in silence.
 *
 * @internal
 */
final class LayoutTest extends TestCase
{
    #[Test]
    public function whatFitsGoesAsItIs(): void
    {
        $message = Message::text('Your order: ', Span::bold('Margherita'))->choices(new Option('y', 'Yes'))->link('Terms', 'https://a.b/c');

        $this->assertEquals([new Outgoing(
            'step',
            [new Span('Your order: '), Span::bold('Margherita')],
            buttons: [new Button('Yes', 'id:0'), new Button('Terms', url: 'https://a.b/c')],
            replyTo: '5',
        )], $this->layOut($message, new Limits(), '5'));
    }

    #[Test]
    public function buttonsThatDoNotFitBecomeAList(): void
    {
        $options = array_map(static fn (int $number): Option => new Option((string) $number, 'Pizza ' . $number), range(1, 4));
        $parts = $this->layOut(Message::text('Which?')->choices(...$options), new Limits(buttons: 3));

        $this->assertSame(["Which?\n\n1. Pizza 1\n2. Pizza 2\n3. Pizza 3\n4. Pizza 4"], $this->texts($parts));
        $this->assertSame([], $parts[0]->buttons);
    }

    #[Test]
    public function oneLongLabelMakesAList(): void
    {
        $message = Message::text('Which?')->choices(new Option('1', 'Yes'), new Option('2', 'No, I have changed my mind'));

        $this->assertSame(
            ["Which?\n\n1. Yes\n2. No, I have changed my mind"],
            $this->texts($this->layOut($message, new Limits(label: 20))),
        );
    }

    /**
     * Answers matter more than links: the links leave first.
     */
    #[Test]
    public function linksGiveTheirPlaceToAnswers(): void
    {
        $message = Message::text('?')->choices(new Option('1', 'Yes'), new Option('2', 'No'))->link('Terms', 'https://a.b/c');
        $parts = $this->layOut($message, new Limits(buttons: 2));

        $this->assertSame(["?\n\nTerms"], $this->texts($parts));
        $this->assertEquals(Span::link('Terms', 'https://a.b/c'), $parts[0]->spans[3]);
        $this->assertCount(2, $parts[0]->buttons);
    }

    #[Test]
    public function withoutStylesLinksAreWritten(): void
    {
        $message = Message::text('See ', Span::link('the terms', 'https://a.b/c'), ' or ', Span::link('https://d.e', 'https://d.e'))
            ->link('Help', 'https://f.g')->attach(Attachment::document('https://h.i/j.pdf', 'Menu'));

        $this->assertSame(
            ["See the terms: https://a.b/c or https://d.e\n\nHelp: https://f.g\n\nMenu: https://h.i/j.pdf"],
            $this->texts($this->layOut($message, new Limits(hasLinks: false, hasStyles: false, hasAttachments: false))),
        );
    }

    #[Test]
    public function aFileThatCannotBeShownIsNotForgotten(): void
    {
        $message = Message::text('Menu')->attach(Attachment::image('/var/menu.png'));

        $this->assertNull(Layout::of($message, new Limits(hasAttachments: false), 'id', 'step', null));
    }

    #[Test]
    public function oneFileAndAShortTextGoTogether(): void
    {
        $image = Attachment::image('a');
        $parts = $this->layOut(Message::text('Menu')->attach($image)->choices(new Option('1', 'Yes')), new Limits());

        $this->assertEquals([new Outgoing('step', [new Span('Menu')], $image, [new Button('Yes', 'id:0')])], $parts);
    }

    /**
     * The buttons are under the text, and the quote is at the first.
     */
    #[Test]
    public function otherwiseFilesGoFirst(): void
    {
        [$one, $two] = [Attachment::image('1'), Attachment::image('2')];
        $yes = new Option('1', 'Yes');
        $button = new Button('Yes', 'id:0');
        $text = [new Span('Menu')];

        $this->assertEquals(
            [new Outgoing('step', [], $one, replyTo: '5'), new Outgoing('step', [], $two), new Outgoing('step', $text, null, [$button])],
            $this->layOut(Message::text('Menu')->attach($one, $two)->choices($yes), new Limits(), '5'),
        );
        $this->assertEquals(
            [new Outgoing('step', [], $one), new Outgoing('step', $text, null, [$button])],
            $this->layOut(Message::text('Menu')->attach($one)->choices($yes), new Limits(caption: 3)),
        );
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('provideALongTextIsSplitWhereItBreathesCases')]
    public function aLongTextIsSplitWhereItBreathes(string $text, array $expected): void
    {
        $this->assertSame($expected, $this->texts($this->layOut(Message::text($text), new Limits(text: 20))));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideALongTextIsSplitWhereItBreathesCases(): iterable
    {
        yield 'exactly' => [str_repeat('a', 20), [str_repeat('a', 20)]];

        yield 'paragraphs before lines' => ["one two\n\nthree\nfour five six", ['one two', "three\nfour five six"]];

        yield 'a heading does not go by itself' => ["one\n\ntwo three four five", ["one\n\ntwo three four", 'five']];

        yield 'lines before words' => ["one two\nthree four five", ['one two', 'three four five']];

        yield 'words' => ['one two three four five', ['one two three four', 'five']];

        yield 'a space right after the limit' => [str_repeat('a', 20) . ' b', [str_repeat('a', 20), 'b']];

        yield 'one long word' => [str_repeat('a', 45), [str_repeat('a', 20), str_repeat('a', 20), 'aaaaa']];

        yield 'an emoji is two units and stays whole' => [str_repeat("\u{1F355}", 11), [str_repeat("\u{1F355}", 10), "\u{1F355}"]];

        yield 'spaces at the end' => [str_repeat('a', 20) . "\n\n", [str_repeat('a', 20)]];
    }

    #[Test]
    public function theLookOutlivesTheSplit(): void
    {
        $message = Message::text('one two ', Span::bold('three four five'), ' six')->choices(new Option('1', 'Yes'));
        $parts = $this->layOut($message, new Limits(text: 20), '5');

        $this->assertEquals([
            new Outgoing('step', [new Span('one two '), Span::bold('three four')], replyTo: '5'),
            new Outgoing('step', [Span::bold('five'), new Span(' six')], null, [new Button('Yes', 'id:0')]),
        ], $parts);
    }

    /**
     * Whatever the text and the limits are, no letter is lost and no part is too long.
     */
    #[Test]
    public function noLetterIsLost(): void
    {
        mt_srand(5);

        for ($case = 0; $case < 300; ++$case) {
            $spans = [];

            for ($number = mt_rand(1, 6); $number > 0; --$number) {
                $text = '';

                for ($length = mt_rand(1, 60); $length > 0; --$length) {
                    $text .= ['a', 'b', ' ', "\n", "\n\n", "\u{44F}", "\u{1F355}"][mt_rand(0, 6)];
                }

                $spans[] = mt_rand(0, 1) === 1 ? Span::bold($text) : new Span($text);
            }

            $message = Message::text('x', ...$spans);
            $limit = mt_rand(20, 60);
            $parts = $this->layOut($message, new Limits(text: $limit));

            foreach ($parts as $part) {
                $this->assertLessThanOrEqual($limit, strlen(mb_convert_encoding($part->plain(), 'UTF-16LE', 'UTF-8')) / 2);
                $this->assertNotSame('', trim($part->plain()));
            }

            $this->assertSame(
                preg_replace('~\\s+~u', '', $message->plain()),
                preg_replace('~\\s+~u', '', implode('', $this->texts($parts))),
            );
        }
    }

    #[Test]
    public function afterTheAnswerTheButtonsGoAndTheLinksStay(): void
    {
        $part = $this->layOut(Message::text('?')->choices(new Option('1', 'Yes'))->link('Terms', 'https://a.b/c'), new Limits())[0];

        $this->assertEquals(
            new Outgoing('step', [new Span('?')], buttons: [new Button('Terms', url: 'https://a.b/c')]),
            Layout::answered($part, null, new Limits()),
        );
        $this->assertSame("?\n\n✓ Yes", Layout::answered($part, 'Yes', new Limits())->plain());
    }

    #[Test]
    public function anAnswerThatDoesNotFitIsNotWritten(): void
    {
        $part = $this->layOut(Message::text(str_repeat('a', 18))->choices(new Option('1', 'Yes')), new Limits(text: 20))[0];

        $this->assertSame(str_repeat('a', 18), Layout::answered($part, 'Yes', new Limits(text: 20))->plain());
    }

    /**
     * @return non-empty-list<Outgoing>
     */
    private function layOut(Message $message, Limits $limits, string|null $replyTo = null): array
    {
        $parts = Layout::of($message, $limits, 'id', 'step', $replyTo) ?? [];

        return count($parts) > 0 ? $parts : $this->fail('It was not laid out.');
    }

    /**
     * @param list<Outgoing> $parts
     *
     * @return list<string>
     */
    private function texts(array $parts): array
    {
        return array_map(static fn (Outgoing $part): string => $part->plain(), $parts);
    }
}
