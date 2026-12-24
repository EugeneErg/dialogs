<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

use InvalidArgumentException;

use function sprintf;

/**
 * A piece of a text with a look of its own. Nothing in $text is markup: a channel escapes it.
 */
final readonly class Span
{
    /**
     * @param string|null $url makes it a link
     * @param Phrase|null $phrase to be said instead of the text; of() fills it
     */
    public function __construct(
        public string $text,
        public Style $style = Style::Plain,
        public string|null $url = null,
        public Phrase|null $phrase = null,
    ) {
        if ($url !== null) {
            self::checkUrl($url);
        }
    }

    public static function of(Phrase|string $text, Style $style = Style::Plain, string|null $url = null): self
    {
        return $text instanceof Phrase ? new self($text->key, $style, $url, $text) : new self($text, $style, $url);
    }

    public static function bold(Phrase|string $text): self
    {
        return self::of($text, Style::Bold);
    }

    public static function italic(Phrase|string $text): self
    {
        return self::of($text, Style::Italic);
    }

    public static function code(Phrase|string $text): self
    {
        return self::of($text, Style::Code);
    }

    public static function link(Phrase|string $text, string $url): self
    {
        return self::of($text, url: $url);
    }

    /**
     * @internal
     */
    public static function checkUrl(string $url): void
    {
        if (preg_match('~^https?://[^\\s]+$~iD', $url) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not an address of a site.', $url));
        }
    }
}
