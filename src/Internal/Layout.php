<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Channel\Button;
use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Message\Attachment;
use EugeneErg\Dialogs\Message\Link;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Message\Span;

use function count;
use function strlen;

/**
 * Lays a message out within the limits of a messenger. Nothing is lost: buttons that do not fit become a numbered list,
 * a long text goes in several messages.
 *
 * @internal
 */
final readonly class Layout
{
    /**
     * @return non-empty-list<Outgoing>|null null when it cannot be done: a file, where files cannot be sent
     */
    public static function of(Message $message, Limits $limits, string $id, string $name, string|null $replyTo): array|null
    {
        $spans = $message->spans;
        $links = $message->links;
        $options = $message->options;

        if ($links !== [] && (!$limits->hasLinks || !self::fit([...$options, ...$links], $limits))) {
            $spans = [...$spans, ...self::listLinks($links)];
            $links = [];
        }

        if (!self::fit($options, $limits)) {
            $spans = [...$spans, ...self::listOptions($options)];
            $options = [];
        }

        $attachments = $message->attachments;

        if (!$limits->hasAttachments) {
            $listed = self::listAttachments($attachments);

            if ($listed === null) {
                return null;
            }

            $spans = [...$spans, ...$listed];
            $attachments = [];
        }

        $spans = $limits->hasStyles ? $spans : self::withoutStyles($spans);
        $buttons = [];

        foreach ($options as $number => $option) {
            $buttons[] = new Button($option->label, Buttons::mark($id, $number));
        }

        foreach ($links as $link) {
            $buttons[] = new Button($link->label, url: $link->url);
        }

        if (count($attachments) === 1 && self::length($spans) <= $limits->caption) {
            return [new Outgoing($name, $spans, $attachments[0], $buttons, $replyTo)];
        }

        $parts = array_map(static fn (Attachment $attachment): Outgoing => new Outgoing($name, [], $attachment), $attachments);

        foreach (self::split($spans, $limits->text) as $part) {
            $parts[] = new Outgoing($name, $part);
        }

        $last = $parts[count($parts) - 1];
        $parts[count($parts) - 1] = new Outgoing($name, $last->spans, buttons: $buttons);
        $parts[0] = new Outgoing($name, $parts[0]->spans, $parts[0]->attachment, $parts[0]->buttons, $replyTo);

        return $parts;
    }

    /**
     * The last part after the answer: without the buttons that no longer work.
     */
    public static function answered(Outgoing $part, string|null $chosen, Limits $limits): Outgoing
    {
        $spans = $part->spans;

        if ($chosen !== null) {
            $written = [...$spans, new Span("\n\n✓ " . $chosen)];
            $limit = $part->attachment === null ? $limits->text : $limits->caption;
            $spans = self::length($written) <= $limit ? $written : $spans;
        }

        $links = array_values(array_filter($part->buttons, static fn (Button $button): bool => $button->url !== null));

        return new Outgoing($part->name, $spans, $part->attachment, $links);
    }

    /**
     * @param list<Link|Option> $buttons
     */
    private static function fit(array $buttons, Limits $limits): bool
    {
        foreach ($buttons as $button) {
            if (self::units($button->label) > $limits->label) {
                return false;
            }
        }

        return count($buttons) <= $limits->buttons;
    }

    /**
     * @param list<Option> $options
     *
     * @return list<Span>
     */
    private static function listOptions(array $options): array
    {
        $lines = [];

        foreach ($options as $number => $option) {
            $lines[] = ($number + 1) . '. ' . $option->label;
        }

        return [new Span("\n\n" . implode("\n", $lines))];
    }

    /**
     * @param list<Link> $links
     *
     * @return list<Span>
     */
    private static function listLinks(array $links): array
    {
        $spans = [new Span("\n")];

        foreach ($links as $link) {
            $spans[] = new Span("\n");
            $spans[] = Span::link($link->label, $link->url);
        }

        return $spans;
    }

    /**
     * @param list<Attachment> $attachments
     *
     * @return list<Span>|null
     */
    private static function listAttachments(array $attachments): array|null
    {
        $spans = [];

        foreach ($attachments as $attachment) {
            if (preg_match('~^https?://\\S+$~iD', $attachment->source) !== 1) {
                return null;
            }

            $spans[] = new Span($spans === [] ? "\n\n" : "\n");
            $spans[] = Span::link($attachment->name ?? $attachment->source, $attachment->source);
        }

        return $spans;
    }

    /**
     * @param list<Span> $spans
     *
     * @return list<Span>
     */
    private static function withoutStyles(array $spans): array
    {
        return [new Span(implode('', array_map(
            static fn (Span $span): string => $span->url === null || $span->url === $span->text
                ? $span->text
                : $span->text . ': ' . $span->url,
            $spans,
        )))];
    }

    /**
     * Between paragraphs if possible, then between lines, then between words.
     *
     * @param list<Span> $spans
     *
     * @return non-empty-list<list<Span>>
     */
    private static function split(array $spans, int $limit): array
    {
        $parts = [];

        while (self::length($spans) > $limit) {
            $text = self::plain($spans);
            $start = mb_substr($text, 0, self::charactersWithin($text, $limit));
            $cut = mb_strlen($start);

            // what is cut at may stand right after the limit
            foreach (["\n\n", "\n", ' '] as $separator) {
                $place = mb_strrpos(mb_substr($text, 0, $cut + mb_strlen($separator)), $separator);

                // a heading must not go by itself because there is an empty line after it
                $isEnough = $separator === ' ' || $place >= intdiv($cut, 4);

                if ($place !== false && $isEnough && trim(mb_substr($text, 0, $place)) !== '') {
                    $cut = $place;

                    break;
                }
            }

            $parts[] = self::slice($spans, 0, $cut);
            $rest = mb_substr($text, $cut);
            $spans = self::slice($spans, $cut + mb_strlen($rest) - mb_strlen(ltrim($rest)), null);
        }

        return trim(self::plain($spans)) === '' && $parts !== [] ? $parts : [...$parts, $spans];
    }

    /**
     * @param list<Span> $spans
     *
     * @return list<Span>
     */
    private static function slice(array $spans, int $from, int|null $to): array
    {
        $slice = [];
        $offset = 0;

        foreach ($spans as $span) {
            $length = mb_strlen($span->text);
            $start = max($from - $offset, 0);
            $end = $to === null ? $length : min($to - $offset, $length);

            if ($start < $end) {
                $slice[] = new Span(mb_substr($span->text, $start, $end - $start), $span->style, $span->url);
            }

            $offset += $length;
        }

        return $slice;
    }

    private static function charactersWithin(string $text, int $units): int
    {
        $count = 0;

        foreach (mb_str_split($text) as $character) {
            $units -= self::units($character);

            if ($units < 0) {
                break;
            }

            ++$count;
        }

        return $count;
    }

    /**
     * @param list<Span> $spans
     */
    private static function length(array $spans): int
    {
        return self::units(self::plain($spans));
    }

    /**
     * @param list<Span> $spans
     */
    private static function plain(array $spans): string
    {
        return implode('', array_map(static fn (Span $span): string => $span->text, $spans));
    }

    private static function units(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }
}
