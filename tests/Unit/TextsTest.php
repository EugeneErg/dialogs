<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Internal\Answers;
use EugeneErg\Dialogs\Internal\Translator;
use EugeneErg\Dialogs\Message\Link;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Message\Phrase;
use EugeneErg\Dialogs\Message\Span;
use EugeneErg\Dialogs\Message\Style;
use EugeneErg\Dialogs\Outbox;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Question;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Testing\Explorer;
use EugeneErg\Dialogs\Testing\Keys;
use EugeneErg\Dialogs\Testing\Talk;
use EugeneErg\Dialogs\Tests\Support\FakeChannel;
use EugeneErg\Dialogs\Tests\Support\FakeInterpreter;
use EugeneErg\Dialogs\Tests\Support\MovingClock;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\Taxi\AskExtra;
use EugeneErg\Dialogs\Tests\Support\Taxi\Car;
use EugeneErg\Dialogs\Tests\Support\Taxi\TaxiOrdered;
use EugeneErg\Dialogs\Tests\Support\Taxi\TaxiScenario;
use EugeneErg\Dialogs\Tests\Support\Taxi\TaxiStart;
use EugeneErg\Dialogs\Tests\Support\Taxi\TaxiTexts;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use EugeneErg\Dialogs\Turn;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function count;

/**
 * Everything is said in the language of the person, and understood in it.
 *
 * @internal
 */
final class TextsTest extends TestCase
{
    private string $file;

    private TestStorageInterface $storage;

    private MovingClock $clock;

    private FakeChannel $channel;

    private FakeInterpreter $interpreter;

    private Engine $engine;

    private int $events = 0;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
        $this->clock = new MovingClock();
        $this->channel = new FakeChannel();
        $this->interpreter = new FakeInterpreter(
            static fn (string $text): string|null => $text === 'побольше' ? 'Большая' : null,
        );
        $this->engine = new Engine(
            new Scenarios([TaxiScenario::class]),
            $this->storage,
            $this->clock,
            interpreter: $this->interpreter,
            texts: new TaxiTexts(),
        );
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[Test]
    public function aQuestionIsAskedInTheLanguageOfThePerson(): void
    {
        $this->start('ru');

        $sent = $this->channel->sent[0][1];
        $this->assertEquals([
            new Span('Какую машину, '),
            Span::bold('Анна {name}'),
            new Span('?'),
        ], $sent->spans, 'the name keeps its look wherever the language puts it');
        $this->assertSame(
            ['Маленькая', 'Большая', 'Цены'],
            array_map(static fn ($button): string => $button->label, $sent->buttons),
        );
    }

    #[Test]
    public function aLabelMayBeWritten(): void
    {
        $this->start('ru');

        $this->assertEquals(new AskExtra('Анна {name}', Car::Big), $this->say('большая', 'ru')->step);
        $this->assertSame('Что-нибудь ещё?', $this->channel->texts()[1] ?? null);
        $this->assertStringContainsString('✓ Большая', $this->channel->edited[0][1]->plain());
    }

    #[Test]
    public function anInterpreterHearsTheSameWords(): void
    {
        $this->start('ru');

        $this->assertEquals(new AskExtra('Анна {name}', Car::Big), $this->say('побольше', 'ru')->step);
        [$question] = $this->interpreter->asked[0];
        $this->assertInstanceOf(Question::class, $question);
        $this->assertSame(['Маленькая', 'Большая'], $question->labels);
        $this->assertSame('Какую машину, Анна {name}?', $question->text);
    }

    /**
     * Nobody has written, and there is no message to take the language from.
     */
    #[Test]
    public function theLanguageIsRemembered(): void
    {
        $this->start(null);
        $this->assertSame('Анна {name}, which car?', $this->channel->texts()[0]);
        $this->say('что?', 'ru');
        $this->clock->move('+2 hours');
        $this->engine->tick();
        $this->outbox()->deliver();

        $this->assertSame("У нас нет «что?»\n\nКакую машину, Анна {name}?", $this->channel->texts()[1]);
        $this->assertSame("Вы здесь?\n\nКакую машину, Анна {name}?", $this->channel->texts()[2]);
        $this->assertNull($this->storage->findActive($this->chat())[0]->user);
        $this->assertSame('ru', $this->storage->findActive($this->chat())[0]->language);

        $this->say('Маленькая', null);
        $this->assertSame('Что-нибудь ещё?', $this->channel->texts()[3], 'not every message tells it');
    }

    /**
     * The button was made in another language, and means the same.
     */
    #[Test]
    public function aButtonOutlivesTheLanguage(): void
    {
        $this->start('en');
        $this->assertEquals(new AskExtra('Анна {name}', Car::Big), $this->press(0, 1, 'ru')->step);

        // and a passed question too
        $this->assertEquals(new AskExtra('Анна {name}', Car::Small), $this->press(0, 0, 'ru')->step);
    }

    /**
     * Two answers of the step have this value. While the words are the same, they tell one from the other.
     */
    #[Test]
    public function aButtonIsNotTakenForAnother(): void
    {
        $this->start('en');
        $this->press(0, 1, 'en');
        $question = $this->press(1, 2, 'ru');
        $this->assertSame(OutcomeStatus::Asked, $question->status);
        $this->assertEquals(new AskExtra('Анна {name}', Car::Big), $question->step, 'it is asked again');

        $this->assertEquals(new TaxiOrdered(Car::Big, true), $this->press(2, 2, 'ru')->result);
        $this->assertSame('Уже едет: Большая', $this->channel->texts()[3] ?? null);
    }

    /**
     * Two dialogs in one chat: when the later is over, the earlier asks again, and nobody has written to it.
     */
    #[Test]
    public function aDialogThatHasWaitedKeepsItsLanguage(): void
    {
        $this->start('ru');
        $first = $this->storage->findActive($this->chat())[0];
        $this->engine->start($this->chat(), new TaxiStart('second'), 'Ann', language: 'en');
        $second = $this->storage->findActive($this->chat())[0];
        $this->assertNotSame($first->id, $second->id);
        $this->storage->pdo()->prepare('UPDATE dialogs SET waiting = ? WHERE id = ?')->execute([$first->id, $second->id]);
        $this->engine->cancel($second->id);
        $this->outbox()->deliver();

        $texts = $this->channel->texts();
        $this->assertSame('Какую машину, Анна {name}?', $texts[count($texts) - 1]);
        $this->assertCount(3, $texts);
    }

    /**
     * A label that is no phrase is all we know of what the button meant.
     */
    #[Test]
    public function anotherLabelIsAnotherAnswer(): void
    {
        $now = [new Option('1', 'Delete all'), Option::of('2', new Phrase('keep'))];
        $translated = [new Option('1', 'Delete all'), new Option('2', 'Keep')];

        $this->assertNull(Answers::findSeen(new Option('1', 'Delete one'), $now, $translated));
        $this->assertSame('2', Answers::findSeen(new Option('2', 'Оставить'), $now, $translated)?->value);
    }

    #[Test]
    public function aHiddenMessageKeepsItsLanguage(): void
    {
        $message = new Incoming($this->chat(), '1', 'Ann', $this->clock->now(), [new Text('secret')], language: 'ru', album: 'A');

        $hidden = $message->withoutParts();
        $this->assertSame([[], 'ru', 'A'], [$hidden->parts, $hidden->language, $hidden->album]);
    }

    /**
     * Whoever answers, the others in the group must understand the next question.
     */
    #[Test]
    public function aGroupKeepsItsLanguage(): void
    {
        $this->engine->start($this->chat(), new TaxiStart('all'), language: 'ru');
        $this->outbox()->deliver();
        $this->say('Большая', 'en');

        $this->assertSame('Что-нибудь ещё?', $this->channel->texts()[1] ?? null);
    }

    #[Test]
    public function withoutTextsThereAreNoPhrases(): void
    {
        $engine = new Engine(new Scenarios([TaxiScenario::class]), $this->storage, $this->clock);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('There are no texts to take "taxi.car" from');
        $engine->start($this->chat(), new TaxiStart('Ann'));
    }

    #[Test]
    public function aTalkSaysKeys(): void
    {
        Talk::with(new TaxiScenario())
            ->start(new TaxiStart('Ann'))
            ->assertSaid('taxi.car {"name":"Ann"}')
            ->press(Car::Big)
            ->say('extra.seat')
            ->assertSaid('taxi.ordered {"car":"car.b"}');
    }

    #[Test]
    public function aTalkMaySayRealTexts(): void
    {
        Talk::with(new TaxiScenario())
            ->texts(new TaxiTexts(), 'ru')
            ->start(new TaxiStart('Ann'))
            ->assertSaid('Какую машину, Ann?')
            ->say('маленькая')
            ->say('С детским креслом')
            ->assertSaid('Уже едет: Маленькая');
    }

    #[Test]
    public function aForgottenTextIsFoundBeforePeopleSeeIt(): void
    {
        $explore = static fn (TaxiTexts $texts): array => Explorer::of(new TaxiScenario())
            ->texts($texts, 'ru')
            ->explore(new TaxiStart('Ann'))
            ->failures;

        $this->assertSame([], $explore(new TaxiTexts()));
        $this->assertStringContainsString('No text for taxi.here', implode("\n", $explore(new TaxiTexts(['taxi.here']))));
    }

    #[Test]
    public function aPhraseWithEverythingInIt(): void
    {
        $turn = new Turn('1', $this->chat(), null, new DateTimeImmutable());
        $phrase = new Phrase('order', [
            'at' => new DateTimeImmutable('2026-01-02 03:04:05'),
            'what' => Span::link(new Phrase('menu'), 'https://a.b/c'),
        ]);
        $translated = (new Translator(new Keys()))->message(
            Message::text('- ', Span::italic($phrase))
                ->choices(Option::of('1', new Phrase('x', ['n' => 1])), Option::of('2', new Phrase('x', ['n' => 2])))
                ->link(new Phrase('site'), 'https://a.b/d'),
            $turn,
        );

        $this->assertEquals([
            new Span('- '),
            Span::italic('order {"at":"2026-01-02 03:04:05","what":"'),
            new Span('menu', Style::Italic, 'https://a.b/c'),
            Span::italic('"}'),
        ], $translated->spans);
        $this->assertEquals([new Option('1', 'x {"n":1}'), new Option('2', 'x {"n":2}')], $translated->options);
        $this->assertEquals([new Link('site', 'https://a.b/d')], $translated->links);
    }

    private function start(string|null $language): void
    {
        // the name looks like a mark of a text, and nothing is put into it
        $this->engine->start($this->chat(), new TaxiStart('Анна {name}'), 'Ann', language: $language);
        $this->outbox()->deliver();
    }

    private function say(string $text, string|null $language): Outcome
    {
        return $this->receive([new Text($text)], null, $language);
    }

    private function press(int $message, int $button, string|null $language): Outcome
    {
        return $this->receive([], $this->channel->sent[$message][1]->buttons[$button]->mark, $language);
    }

    /**
     * @param list<object> $parts
     */
    private function receive(array $parts, string|null $button, string|null $language): Outcome
    {
        $outcome = $this->engine->receive(new Incoming(
            $this->chat(),
            'event ' . ++$this->events,
            'Ann',
            $this->clock->now(),
            $parts,
            $button,
            language: $language,
        ));
        $this->outbox()->deliver();

        return $outcome;
    }

    private function outbox(): Outbox
    {
        return new Outbox($this->engine, $this->storage, ['fake' => $this->channel], $this->clock);
    }

    private function chat(): Chat
    {
        return new Chat('fake', '7');
    }
}
