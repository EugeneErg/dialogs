<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use Closure;
use DateInterval;
use DomainException;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\JournalInterface;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\RouterInterface;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Journal\Heard;
use EugeneErg\Dialogs\Journal\Said;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Routing\Open;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Tests\Support\Card\AskCard;
use EugeneErg\Dialogs\Tests\Support\Card\AskName;
use EugeneErg\Dialogs\Tests\Support\Card\CardAdded;
use EugeneErg\Dialogs\Tests\Support\Card\CardScenario;
use EugeneErg\Dialogs\Tests\Support\Card\CardStart;
use EugeneErg\Dialogs\Tests\Support\FakeInterpreter;
use EugeneErg\Dialogs\Tests\Support\MovingClock;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskAddress;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskSize;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaStart;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function is_string;

use const JSON_THROW_ON_ERROR;

/**
 * Links, the journal, and what must not be in it.
 *
 * @internal
 */
final class PrivacyTest extends TestCase
{
    private string $file;

    private TestStorageInterface $storage;

    private MovingClock $clock;

    private FakeInterpreter $interpreter;

    private Engine $engine;

    private int $lines = 0;

    /**
     * @var list<Heard>
     */
    private array $heard = [];

    /**
     * @var list<Incoming>
     */
    private array $replies = [];

    /**
     * @var list<ResultInterface>
     */
    private array $about = [];

    private int $events = 0;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
        // in the same database, as it must be: a rollback takes the lines back
        $this->storage->pdo()->exec('DROP TABLE IF EXISTS talk');
        $this->storage->pdo()->exec('CREATE TABLE talk (id INTEGER PRIMARY KEY, line TEXT NOT NULL)');
        $this->clock = new MovingClock();
        $this->interpreter = new FakeInterpreter(static fn (): null => null);
        $this->engine = new Engine(
            new Scenarios([CardScenario::class, PizzaScenario::class]),
            $this->storage,
            $this->clock,
            $this->router(),
            interpreter: $this->interpreter,
            journal: $this->journal(),
        );
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[Test]
    public function aLinkBeginsAPreparedDialog(): void
    {
        $code = $this->engine->invite(new PizzaStart(7), new DateInterval('PT1H'));
        $this->assertMatchesRegularExpression('~^[0-9a-f]{32}$~D', $code);

        $this->assertEquals(new AskSize(7), $this->receive('/start ' . $code, invitation: $code)->step);
        $this->assertSame(OutcomeStatus::Asked, $this->receive('/start ' . $code, invitation: $code)->status, 'the second time it is a word');
        $this->assertCount(1, $this->storage->findActive($this->chat()));
    }

    #[Test]
    public function anOldOrAWrongLinkIsAnOrdinaryMessage(): void
    {
        $code = $this->engine->invite(new PizzaStart(7), new DateInterval('PT1H'));
        $this->clock->move('+1 hour');

        $this->assertSame(OutcomeStatus::Ignored, $this->receive('/start', invitation: $code)->status);
        $this->assertSame(OutcomeStatus::Ignored, $this->receive('/start', invitation: 'unknown')->status);
    }

    /**
     * One who has read the database cannot come by a link of another.
     */
    #[Test]
    public function theDatabaseDoesNotKnowTheCode(): void
    {
        $code = $this->engine->invite(new PizzaStart(7), new DateInterval('PT1H'));

        $this->assertStringNotContainsString($code, $this->database());
        $this->assertStringContainsString(hash('sha256', $code), $this->database());
    }

    #[Test]
    public function theJournalKeepsTheTalk(): void
    {
        $this->receive('hello');
        $this->engine->start($this->chat(), new PizzaStart(7), 'Ann');
        $this->receive('any');
        $this->receive(null, button: ($this->storage->lastMessage($this->chat())->id ?? '') . ':1');
        $this->receive('The Moon');

        $this->assertSame([
            'Ann: hello',
            'pizza.size: What size?',
            'Ann*: any',
            'pizza.size: What size?',
            'Ann*: [40 cm]',
            'pizza.address: A pizza of 40 cm. Where to?',
            'Ann*: The Moon',
            'pizza.out-of-area: We do not go there',
        ], $this->talk());
    }

    /**
     * Once, though the message was handled twice because of the interpreter.
     */
    #[Test]
    public function anUnclearWordIsKeptOnce(): void
    {
        $this->engine->start($this->chat(), new PizzaStart(7), 'Ann');
        $this->receive('any');

        $this->assertCount(1, $this->interpreter->asked);
        $this->assertCount(1, $this->heard);
    }

    #[Test]
    public function aSecretGoesNowhere(): void
    {
        $this->engine->start($this->chat(), new CardStart(5), 'Ann');
        $this->receive('it is 4111 1111');
        $this->assertEquals(new AskName(5, '41111111'), $this->receive('41111111')->step);
        $this->assertStringContainsString('41111111', $this->database(), 'the dialog needs it');
        $this->assertEquals(new CardAdded(5, '41111111', 'ANN LEE'), $this->receive('ANN LEE')->result);

        $this->assertSame([], $this->interpreter->asked);
        $this->assertSame([
            'card.number: The number of the card?',
            'Ann*: (hidden)',
            'card.number: The number of the card?',
            'Ann*: (hidden)',
            'card.name: The name on the card?',
            'Ann*: ANN LEE',
            'card.added: The card is added',
        ], $this->talk());
        $this->assertNull($this->heard[0]->message->text());
        $this->assertStringNotContainsString('41111111', $this->database());
        $this->assertStringNotContainsString('ANN LEE', $this->database());
    }

    #[Test]
    public function whatIsLeftOfAResultIsEnoughToReply(): void
    {
        $this->engine->start($this->chat(), new CardStart(5), 'Ann');
        $this->receive('41111111');
        $this->receive('ANN LEE');
        $this->send();
        $this->receive('41111112', replyTo: 'out-card.number');
        $this->assertStringNotContainsString('4111111', implode('', $this->talk()));
        $this->about = $this->replies = [];
        $this->receive('remove it', replyTo: 'out-card.added');

        $this->assertEquals([new CardAdded(5, null)], $this->about);
        $this->assertSame('remove it', $this->replies[0]->text());
    }

    /**
     * The step of the name holds the number of the card, and has not been kept.
     */
    #[Test]
    public function oneCannotGoBackToAStepWithASecret(): void
    {
        $this->engine->start($this->chat(), new CardStart(5), 'Ann');
        $this->receive('41111111');
        $this->send();
        $this->assertEquals(new AskCard(5), $this->receive('41111112', replyTo: 'out-card.number')->step);
        $this->assertStringNotContainsString('4111111', implode('', $this->talk()), 'it is an answer to the secret question');

        $this->assertSame(OutcomeStatus::Stale, $this->receive('ANN LEE', replyTo: 'out-card.name')->status);
    }

    /**
     * The new version has no such step: nobody can say that it was no secret.
     */
    #[Test]
    public function anAnswerToAnUnknownStepIsHidden(): void
    {
        $this->engine->start($this->chat(), new CardStart(5), 'Ann');
        $this->receive('41111111');
        $this->send();
        $this->storage->pdo()->exec("UPDATE messages SET name = 'card.gone' WHERE name = 'card.number'");
        $this->receive('41111112', replyTo: 'out-card.number');

        $this->assertStringNotContainsString('4111111', implode('', $this->talk()));
    }

    /**
     * It has failed three times: nobody knows what was in it, and it may be a secret.
     */
    #[Test]
    public function aMessagePutAsideIsHidden(): void
    {
        $engine = new Engine(
            new Scenarios([PizzaScenario::class], static fn (): object => throw new DomainException('broken')),
            $this->storage,
            $this->clock,
            $this->router(),
            journal: $this->journal(),
        );
        $this->engine->start($this->chat(), new PizzaStart(7), 'Ann');
        $message = $this->message('40 cm');

        foreach ([1, 2] as $_) {
            try {
                $engine->receive($message);
            } catch (DomainException) {
            }
        }

        $this->assertSame(OutcomeStatus::Failed, $engine->receive($message)->status);
        $this->assertSame(['pizza.size: What size?', 'Ann: (hidden)'], $this->talk());
        $this->assertNull($this->heard[array_key_last($this->heard) ?? 0]->message->text());
        $this->assertEquals(new AskAddress(7, Size::Big), $this->receive('40 cm')->step);
    }

    private function router(): RouterInterface
    {
        return new class(function (ResultInterface $about, Incoming $message): void {
            $this->about[] = $about;
            $this->replies[] = $message;
        }) implements RouterInterface {
            /**
             * @param Closure(ResultInterface, Incoming): void $spy
             */
            public function __construct(private readonly Closure $spy)
            {
            }

            public function command(Incoming $message): Open|null
            {
                return null;
            }

            public function reply(ResultInterface $about, Incoming $message): Open|null
            {
                ($this->spy)($about, $message);

                return null;
            }

            public function other(Incoming $message): Open|null
            {
                return null;
            }
        };
    }

    private function journal(): JournalInterface
    {
        return new class(function (Heard|Said $line): void {
            if ($line instanceof Heard) {
                $this->heard[] = $line;
            }

            $text = $line instanceof Said
                ? $line->name . ': ' . $line->message->plain()
                : $line->message->person . ($line->dialogId === null ? '' : '*') . ': ' . match (true) {
                    $line->isHidden => '(hidden)',
                    $line->chosen !== null => '[' . $line->chosen . ']',
                    default => $line->message->text() ?? '',
                };
            $this->storage->pdo()->prepare('INSERT INTO talk VALUES (?, ?)')->execute([++$this->lines, $text]);
        }) implements JournalInterface {
            /**
             * @param Closure(Heard|Said): void $write
             */
            public function __construct(private readonly Closure $write)
            {
            }

            public function heard(Heard $line): void
            {
                ($this->write)($line);
            }

            public function said(Said $line): void
            {
                ($this->write)($line);
            }
        };
    }

    /**
     * @return list<string>
     */
    private function talk(): array
    {
        $rows = $this->storage->pdo()->query('SELECT line FROM talk ORDER BY id');
        $lines = [];

        foreach ($rows === false ? [] : $rows->fetchAll(PDO::FETCH_COLUMN) as $line) {
            $lines[] = is_string($line) ? $line : '';
        }

        return $lines;
    }

    /**
     * Everything goes, and the ids are "out-" with the name of the step.
     */
    private function send(): void
    {
        $now = $this->clock->now();

        while (($message = $this->storage->lease($now, $now->modify('+1 minute'), null)) !== null) {
            $this->storage->addSent($message->id, 'out-' . $message->name, $now);
            $this->storage->finish($message->id, null, $now);
        }
    }

    /**
     * All the rows of all the tables.
     */
    private function database(): string
    {
        $text = '';

        foreach (['dialogs', 'events', 'invitations', 'messages', 'sent'] as $table) {
            $rows = $this->storage->pdo()->query('SELECT * FROM ' . $table);
            $text .= json_encode($rows === false ? [] : $rows->fetchAll(), JSON_THROW_ON_ERROR);
        }

        return $text;
    }

    private function receive(
        string|null $text,
        string|null $button = null,
        string|null $invitation = null,
        string|null $replyTo = null,
    ): Outcome {
        return $this->engine->receive($this->message($text, $button, $invitation, $replyTo));
    }

    private function message(
        string|null $text,
        string|null $button = null,
        string|null $invitation = null,
        string|null $replyTo = null,
    ): Incoming {
        return new Incoming(
            $this->chat(),
            'event ' . ++$this->events,
            'Ann',
            $this->clock->now(),
            $text === null ? [] : [new Text($text)],
            $button,
            null,
            $replyTo,
            $invitation,
        );
    }

    private function chat(): Chat
    {
        return new Chat('fake', '7');
    }
}
