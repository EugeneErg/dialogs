<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

use EugeneErg\Dialogs\Attributes\Items;
use EugeneErg\Dialogs\Contracts\LabelInterface;
use InvalidArgumentException;

use function sprintf;

/**
 * What is said to a person, with nothing of any messenger in it.
 */
final readonly class Message
{
    /**
     * @internal use text()
     *
     * @param list<Span> $spans
     * @param list<Attachment> $attachments
     * @param list<Option> $options
     * @param list<Link> $links
     */
    public function __construct(
        #[Items(Span::class)]
        public array $spans,
        #[Items(Attachment::class)]
        public array $attachments = [],
        #[Items(Option::class)]
        public array $options = [],
        #[Items(Link::class)]
        public array $links = [],
        public AfterAnswer $afterAnswer = AfterAnswer::RemoveButtons,
        public bool $isReply = false,
    ) {
        if (trim($this->plain()) === '') {
            throw new InvalidArgumentException('A message must have a text.');
        }

        $labels = [];

        foreach ($options as $option) {
            // two phrases with one key may differ in what is put into them
            if ($option->phrase !== null) {
                continue;
            }

            $label = mb_strtolower(trim($option->label));

            if (isset($labels[$label])) {
                throw new InvalidArgumentException(sprintf('Two answers have the same label "%s".', $option->label));
            }

            $labels[$label] = true;
        }
    }

    /**
     * Text('Your order: ', Span::bold('Margherita'), ', 40 cm'), or a Phrase in the language of the person.
     */
    public static function text(Phrase|Span|string ...$text): self
    {
        return new self(self::spans($text));
    }

    /**
     * @param array<Phrase|Span|string> $text
     *
     * @return list<Span>
     */
    private static function spans(array $text): array
    {
        return array_values(array_map(static fn (Phrase|Span|string $span): Span => $span instanceof Span ? $span : Span::of($span), $text));
    }

    /**
     * Adds a text after an empty line.
     */
    public function paragraph(Phrase|Span|string ...$text): self
    {
        return $this->with(['spans' => [...$this->spans, new Span("\n\n"), ...self::spans($text)]]);
    }

    /**
     * Answers to choose from. The labels must differ: a person may write one instead of pressing it.
     */
    public function choices(LabelInterface ...$answers): self
    {
        return $this->with(['options' => [...$this->options, ...array_map(Option::from(...), array_values($answers))]]);
    }

    public function link(Phrase|string $label, string $url): self
    {
        return $this->with(['links' => [...$this->links, Link::of($label, $url)]]);
    }

    public function attach(Attachment ...$attachments): self
    {
        return $this->with(['attachments' => [...$this->attachments, ...array_values($attachments)]]);
    }

    public function afterAnswer(AfterAnswer $afterAnswer): self
    {
        return $this->with(['afterAnswer' => $afterAnswer]);
    }

    /**
     * Quotes the message of the person. After a press of a button there is nothing to quote, and it changes nothing.
     */
    public function asReply(): self
    {
        return $this->with(['isReply' => true]);
    }

    /**
     * The same message with a remark before it.
     */
    public function withNote(Phrase|string $note): self
    {
        return $note === '' ? $this : $this->with(['spans' => [Span::of($note), new Span("\n\n"), ...$this->spans]]);
    }

    /**
     * The text without its look. In a message that is not translated yet, the keys instead of phrases.
     */
    public function plain(): string
    {
        return implode('', array_map(static fn (Span $span): string => $span->text, $this->spans));
    }

    /**
     * @param array{
     *     spans?: list<Span>,
     *     attachments?: list<Attachment>,
     *     options?: list<Option>,
     *     links?: list<Link>,
     *     afterAnswer?: AfterAnswer,
     *     isReply?: bool,
     * } $changes
     */
    private function with(array $changes): self
    {
        return new self(
            $changes['spans'] ?? $this->spans,
            $changes['attachments'] ?? $this->attachments,
            $changes['options'] ?? $this->options,
            $changes['links'] ?? $this->links,
            $changes['afterAnswer'] ?? $this->afterAnswer,
            $changes['isReply'] ?? $this->isReply,
        );
    }
}
