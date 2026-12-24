<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Contracts\TextsInterface;
use EugeneErg\Dialogs\Message\Link;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Message\Phrase;
use EugeneErg\Dialogs\Message\Span;
use EugeneErg\Dialogs\Message\Style;
use EugeneErg\Dialogs\Turn;
use LogicException;

use function count;
use function sprintf;

use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * Turns phrases into words. After it a message is only what the person sees.
 *
 * @internal
 */
final readonly class Translator
{
    // letters for private use: no language has them, and no translation changes them
    private const string OPEN = "\u{E000}";

    private const string CLOSE = "\u{E001}";

    public function __construct(private TextsInterface|null $texts)
    {
    }

    /**
     * @param list<list<Span>> $marked
     *
     * @return list<Span>
     */
    private static function unmark(string $text, array $marked): array
    {
        $parts = preg_split('~' . self::OPEN . '(\\d+)' . self::CLOSE . '~u', $text, flags: PREG_SPLIT_DELIM_CAPTURE);
        $spans = [];

        // a text that is not UTF-8 cannot be split, and no messenger would take it
        foreach ($parts === false ? throw new LogicException('The text is not UTF-8.') : $parts as $number => $part) {
            if ($number % 2 === 1) {
                array_push($spans, ...$marked[(int) $part] ?? []);
            } elseif ($part !== '') {
                $spans[] = new Span($part);
            }
        }

        return $spans;
    }

    public function message(Message $message, Turn $turn): Message
    {
        $spans = [];

        foreach ($message->spans as $span) {
            array_push($spans, ...$this->span($span, $turn));
        }

        return new Message(
            $spans,
            $message->attachments,
            $this->options($message, $turn),
            array_map(fn (Link $link): Link => $link->phrase === null
                ? $link
                : new Link($this->plain($link->phrase, $turn), $link->url), $message->links),
            $message->afterAnswer,
            $message->isReply,
        );
    }

    /**
     * @return list<Option>
     */
    public function options(Message $message, Turn $turn): array
    {
        return array_map(fn (Option $option): Option => $option->phrase === null
            ? $option
            : new Option($option->value, $this->plain($option->phrase, $turn), $option->enum), $message->options);
    }

    /**
     * @return list<Span>
     */
    private function span(Span $span, Turn $turn): array
    {
        return $span->phrase === null ? [$span] : array_map(static fn (Span $part): Span => new Span(
            $part->text,
            $part->style === Style::Plain ? $span->style : $part->style,
            $part->url ?? $span->url,
        ), $this->phrase($span->phrase, $turn));
    }

    private function plain(Phrase $phrase, Turn $turn): string
    {
        return implode('', array_map(static fn (Span $span): string => $span->text, $this->phrase($phrase, $turn)));
    }

    /**
     * @return list<Span>
     */
    private function phrase(Phrase $phrase, Turn $turn): array
    {
        if ($this->texts === null) {
            throw new LogicException(sprintf('There are no texts to take "%s" from: give a TextsInterface.', $phrase->key));
        }

        $marked = $params = [];

        foreach ($phrase->params as $name => $value) {
            if ($value instanceof Span) {
                $params[$name] = self::OPEN . count($marked) . self::CLOSE;
                $marked[] = $this->span($value, $turn);
            } else {
                $params[$name] = $value instanceof Phrase ? $this->plain($value, $turn) : $value;
            }
        }

        return self::unmark($this->texts->text($phrase->key, $params, $turn), $marked);
    }
}
