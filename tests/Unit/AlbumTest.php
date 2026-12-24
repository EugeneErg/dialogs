<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use Closure;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\JournalInterface;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\RouterInterface;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\File;
use EugeneErg\Dialogs\Input\Files;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Journal\Heard;
use EugeneErg\Dialogs\Journal\Said;
use EugeneErg\Dialogs\Message\AttachmentKind;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Routing\Mode;
use EugeneErg\Dialogs\Routing\Open;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Tests\Support\Album\AskPhotos;
use EugeneErg\Dialogs\Tests\Support\Album\AskPlate;
use EugeneErg\Dialogs\Tests\Support\Album\AskStory;
use EugeneErg\Dialogs\Tests\Support\Album\ClaimMade;
use EugeneErg\Dialogs\Tests\Support\Album\ClaimScenario;
use EugeneErg\Dialogs\Tests\Support\Album\ClaimStart;
use EugeneErg\Dialogs\Tests\Support\MovingClock;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Photos sent together come as events of their own.
 *
 * @internal
 */
final class AlbumTest extends TestCase
{
    private string $file;

    private TestStorageInterface $storage;

    private MovingClock $clock;

    private Engine $engine;

    /**
     * @var list<string|null> texts, or null when hidden
     */
    private array $heard = [];

    private int $events = 0;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
        $this->clock = new MovingClock();
        $this->engine = new Engine(
            new Scenarios([ClaimScenario::class]),
            $this->storage,
            $this->clock,
            $this->router(),
            journal: $this->journal(),
        );
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[Test]
    public function theRestDoesNotHaveTheNextQuestionRepeated(): void
    {
        $this->engine->start($this->chat(), new ClaimStart(), 'Ann');

        $this->assertEquals(new AskStory('1'), $this->photo('1', 'A')->step);
        $this->assertEquals(new Outcome(OutcomeStatus::Ignored), $this->photo('2', 'A'));
        $this->assertSame(OutcomeStatus::Ignored, $this->photo('3', 'A')->status);
        $this->assertSame(['', null, null], $this->heard);
        $this->assertEquals(new AskPhotos('1'), $this->receive([new Text('He hit me')])->step);
    }

    /**
     * When the step wants no photo at all, the person is told so once.
     */
    #[Test]
    public function aWrongAlbumIsAnsweredOnce(): void
    {
        $this->engine->start($this->chat(), new ClaimStart(), 'Ann');
        $this->photo('1', 'A');

        $this->assertSame(OutcomeStatus::Asked, $this->photo('2', 'B')->status);
        $this->assertSame(OutcomeStatus::Ignored, $this->photo('3', 'B')->status);
        $this->assertSame(OutcomeStatus::Asked, $this->photo('4', null)->status, 'a photo by itself');
        $this->assertSame(OutcomeStatus::Asked, $this->photo('5', null)->status);
    }

    #[Test]
    public function aStepThatGathersGetsAll(): void
    {
        $this->engine->start($this->chat(), new ClaimStart(), 'Ann');
        $this->photo('1', 'A');
        $this->receive([new Text('He hit me')]);
        $this->photo('2', 'B');
        $this->photo('3', 'B');
        $this->assertSame(OutcomeStatus::Ignored, $this->photo('x', 'B', 'Bob')->status, 'it is of Ann');
        $this->photo('4', 'B');
        $this->photo('5', 'C');

        $this->assertEquals(
            new ClaimMade('1', ['2', '3', '4', '5']),
            $this->receive([new Text('That is all')])->result,
        );
    }

    /**
     * Three screenshots to the support are one dialog, not three.
     */
    #[Test]
    public function anAlbumBeginsOneDialog(): void
    {
        $this->assertEquals(new AskPlate(), $this->photo('1', 'A')->step);
        // the new dialog waits for a photo, and here it is
        $this->assertEquals(new AskStory('2'), $this->photo('2', 'A')->step);
        $this->assertSame(OutcomeStatus::Ignored, $this->photo('3', 'A')->status);

        $this->assertCount(1, $this->storage->findActive($this->chat()));
    }

    /**
     * The photo goes to the dialog of the question it replies to, and not to the last one.
     */
    #[Test]
    public function anAlbumMayBeAReply(): void
    {
        $this->engine->start($this->chat(), new ClaimStart(), 'Ann');
        $this->photo('1', 'A');
        $this->receive([new Text('He hit me')]);
        $now = $this->clock->now();
        $gathers = $this->storage->lastMessage($this->chat());
        $this->assertNotNull($gathers);
        $this->storage->addSent($gathers->id, '100', $now);
        $this->engine->start($this->chat(), new ClaimStart(), 'Ann');

        $this->assertEquals(new AskPhotos('1', ['2']), $this->photo('2', 'B', replyTo: '100')->step);
        $this->engine->start($this->chat(), new ClaimStart(), 'Ann');
        $this->assertEquals(new AskPhotos('1', ['2', '3']), $this->photo('3', 'B', replyTo: '100')->step);
    }

    /**
     * Without a reply only the last dialog is asked, as for any message.
     */
    #[Test]
    public function anAlbumDoesNotWander(): void
    {
        $this->engine->start($this->chat(), new ClaimStart(), 'Ann');
        $this->photo('1', null);
        $this->receive([new Text('He hit me')]);
        $this->engine->start($this->chat(), new ClaimStart(), 'Ann');
        $this->assertEquals(new AskStory('2'), $this->photo('2', 'A')->step);

        $this->assertSame(OutcomeStatus::Ignored, $this->photo('3', 'A')->status, 'the first dialog gathers photos');
    }

    /**
     * After a day nobody remembers the question.
     */
    #[Test]
    public function aForgottenDialogGetsNoAlbum(): void
    {
        $this->engine->start($this->chat(), new ClaimStart(), 'Bob');
        $this->clock->move('+2 days');
        $this->photo('1', 'A', 'Eve');

        $this->assertSame(OutcomeStatus::Ignored, $this->photo('2', 'A', 'Bob')->status);
    }

    private function router(): RouterInterface
    {
        return new class() implements RouterInterface {
            public function command(Incoming $message): Open|null
            {
                return null;
            }

            public function reply(ResultInterface $about, Incoming $message): Open|null
            {
                return null;
            }

            public function other(Incoming $message): Open
            {
                return new Open(new ClaimStart(), Mode::Beside);
            }
        };
    }

    private function journal(): JournalInterface
    {
        return new class(function (Heard $line): void {
            $this->heard[] = $line->isHidden ? null : $line->message->text() ?? '';
        }) implements JournalInterface {
            /**
             * @param Closure(Heard): void $write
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
            }
        };
    }

    private function photo(string $id, string|null $album, string $person = 'Ann', string|null $replyTo = null): Outcome
    {
        return $this->receive([new Files([new File(AttachmentKind::Image, $id)])], $album, $person, $replyTo);
    }

    /**
     * @param list<object> $parts
     */
    private function receive(
        array $parts,
        string|null $album = null,
        string $person = 'Ann',
        string|null $replyTo = null,
    ): Outcome {
        return $this->engine->receive(new Incoming(
            $this->chat(),
            'event ' . ++$this->events,
            $person,
            $this->clock->now(),
            $parts,
            replyTo: $replyTo,
            album: $album,
        ));
    }

    private function chat(): Chat
    {
        return new Chat('fake', '7');
    }
}
