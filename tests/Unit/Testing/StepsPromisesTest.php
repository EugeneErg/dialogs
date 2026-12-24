<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit\Testing;

use DateTimeImmutable;
use EugeneErg\Dialogs\Attributes\Items;
use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\UpgradeInterface;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Testing\StepsPromises;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;

use function count;
use function is_array;

/**
 * The shop has had one version, and here are the next ones.
 *
 * @internal
 */
final class StepsPromisesTest extends TestCase
{
    use StepsPromises;

    private string $file;

    /**
     * @var class-string
     */
    private string $version = ShopOne::class;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        file_put_contents($this->file, '{}');
        $this->remember();
    }

    protected function tearDown(): void
    {
        putenv('DIALOGS_REMEMBER');
        unlink($this->file);
    }

    /**
     * @param class-string $version
     */
    #[Test]
    #[DataProvider('provideAGoodVersionReadsOldDialogsCases')]
    public function aGoodVersionReadsOldDialogs(string $version): void
    {
        $this->version = $version;
        $this->testDialogsOfAllVersionsAreRead();

        $this->assertNotNull($this->failureOfFile(), 'the file must learn of the change');
        $this->remember();
        $this->assertNull($this->failureOfFile());
        $this->testDialogsOfAllVersionsAreRead();
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function provideAGoodVersionReadsOldDialogsCases(): iterable
    {
        yield 'a field with a default' => [ShopWithNote::class];

        yield 'an upgrade' => [ShopWithUpgrade::class];

        yield 'a step in place of another, a renamed scenario and result' => [ShopRenamed::class];
    }

    /**
     * @param class-string $version
     */
    #[Test]
    #[DataProvider('provideABadVersionIsStoppedCases')]
    public function aBadVersionIsStopped(string $version, string $problem): void
    {
        $this->version = $version;

        try {
            $this->testDialogsOfAllVersionsAreRead();
        } catch (ExpectationFailedException $exception) {
            $this->assertStringContainsString($problem, $exception->getComparisonFailure()?->getActualAsString() ?? '');

            return;
        }

        $this->fail('People would be left without an answer.');
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function provideABadVersionIsStoppedCases(): iterable
    {
        yield 'a new field without a default' => [ShopWithField::class, '$note is not in the stored data and has no default'];

        yield 'a field that may no longer be null' => [ShopWithPrice::class, 'does not accept its stored data'];

        yield 'a case that is no more' => [ShopWithOneSize::class, 'has no such case any more'];

        yield 'a step that is no more' => [ShopWithoutStep::class, 'There is no step "shop.lines"'];
    }

    /**
     * The first version is forgotten by the code of the third, and still there are dialogs of it.
     */
    #[Test]
    public function allVersionsAreRemembered(): void
    {
        $this->version = ShopWithNote::class;
        $this->remember();
        $this->version = ShopWithField::class;

        $this->expectException(ExpectationFailedException::class);
        $this->testDialogsOfAllVersionsAreRead();
    }

    protected function scenarios(): Scenarios
    {
        return new Scenarios([$this->version]);
    }

    protected function file(): string
    {
        return $this->file;
    }

    private function remember(): void
    {
        putenv('DIALOGS_REMEMBER=1');
        $this->testTheFileKnowsThePresentVersion();
        putenv('DIALOGS_REMEMBER');
    }

    private function failureOfFile(): string|null
    {
        try {
            $this->testTheFileKnowsThePresentVersion();
        } catch (ExpectationFailedException $exception) {
            return $exception->getMessage();
        }

        return null;
    }
}

final readonly class ShopStart
{
    public function __construct(public int $id)
    {
    }
}

final readonly class Line
{
    public function __construct(public string $name, public Size $size, public self|null $extra = null)
    {
    }
}

#[Step('shop.lines')]
final readonly class LinesOne implements StepInterface
{
    /**
     * @param list<Line> $lines
     */
    public function __construct(
        #[Items(Line::class)]
        public array $lines,
        public Size $size,
        public DateTimeImmutable $at,
        public float|null $price,
    ) {
    }

    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Step('shop.lines')]
final readonly class LinesWithNote implements StepInterface
{
    /**
     * @param list<Line> $lines
     */
    public function __construct(
        #[Items(Line::class)]
        public array $lines,
        public Size $size,
        public string $note = '',
    ) {
    }

    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Step('shop.lines')]
final readonly class LinesWithField implements StepInterface
{
    public function __construct(public string $note)
    {
    }

    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Step('shop.lines')]
final readonly class LinesUpgraded implements StepInterface, UpgradeInterface
{
    public function __construct(public int $count, public string $size)
    {
    }

    public static function upgrade(array $data): array
    {
        return isset($data['count']) ? $data : [
            'count' => count(is_array($data['lines'] ?? null) ? $data['lines'] : []),
            'size' => $data['size'] ?? '',
        ];
    }

    public function message(): Message
    {
        return Message::text('?');
    }
}

enum OneSize: string
{
    case Small = '30';
}

#[Step('shop.lines')]
final readonly class LinesOfOneSize implements StepInterface
{
    public function __construct(public OneSize $size)
    {
    }

    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Step('shop.confirm', was: ['shop.lines'])]
final readonly class Confirm implements StepInterface
{
    public function __construct(public Size $size)
    {
    }

    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Step('shop.other')]
final readonly class Other implements StepInterface
{
    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Result('shop.done')]
final readonly class Done implements ResultInterface
{
    public function __construct(public int $order)
    {
    }

    public function message(): Message|null
    {
        return null;
    }
}

#[Result('market.done', was: ['shop.done'])]
final readonly class DoneRenamed implements ResultInterface
{
    public function __construct(public int $order)
    {
    }

    public function message(): Message|null
    {
        return null;
    }
}

#[Scenario('shop')]
final readonly class ShopOne
{
    public function start(ShopStart $start): LinesOne
    {
        return new LinesOne([], Size::Big, new DateTimeImmutable(), null);
    }

    public function answer(LinesOne $step, string $text): Done
    {
        return new Done(1);
    }
}

#[Scenario('shop')]
final readonly class ShopWithNote
{
    public function start(ShopStart $start): LinesWithNote
    {
        return new LinesWithNote([], Size::Big);
    }

    public function answer(LinesWithNote $step, string $text): Done
    {
        return new Done(1);
    }
}

#[Scenario('shop')]
final readonly class ShopWithField
{
    public function start(ShopStart $start): LinesWithField
    {
        return new LinesWithField('');
    }

    public function answer(LinesWithField $step, string $text): Done
    {
        return new Done(1);
    }
}

#[Scenario('shop')]
final readonly class ShopWithUpgrade
{
    public function start(ShopStart $start): LinesUpgraded
    {
        return new LinesUpgraded(0, '');
    }

    public function answer(LinesUpgraded $step, string $text): Done
    {
        return new Done(1);
    }
}

#[Step('shop.lines')]
final readonly class LinesWithPrice implements StepInterface
{
    public function __construct(public float $price)
    {
    }

    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Scenario('shop')]
final readonly class ShopWithPrice
{
    public function start(ShopStart $start): LinesWithPrice
    {
        return new LinesWithPrice(1.0);
    }

    public function answer(LinesWithPrice $step, string $text): Done
    {
        return new Done(1);
    }
}

#[Scenario('shop')]
final readonly class ShopWithOneSize
{
    public function start(ShopStart $start): LinesOfOneSize
    {
        return new LinesOfOneSize(OneSize::Small);
    }

    public function answer(LinesOfOneSize $step, string $text): Done
    {
        return new Done(1);
    }
}

#[Scenario('shop')]
final readonly class ShopWithoutStep
{
    public function start(ShopStart $start): Other
    {
        return new Other();
    }

    public function answer(Other $step, string $text): Done
    {
        return new Done(1);
    }
}

#[Scenario('market', was: ['shop'])]
final readonly class ShopRenamed
{
    public function start(ShopStart $start): Confirm
    {
        return new Confirm(Size::Big);
    }

    public function answer(Confirm $step, string $text): DoneRenamed
    {
        return new DoneRenamed(1);
    }
}
