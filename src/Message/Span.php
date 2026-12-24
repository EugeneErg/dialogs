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
     */
    public function __construct(
        public string $text,
        public Style $style = Style::Plain,
        public string|null $url = null,
    ) {
        if ($url !== null) {
            self::checkUrl($url);
        }
    }

    public static function bold(string $text): self
    {
        return new self($text, Style::Bold);
    }

    public static function italic(string $text): self
    {
        return new self($text, Style::Italic);
    }

    public static function code(string $text): self
    {
        return new self($text, Style::Code);
    }

    public static function link(string $text, string $url): self
    {
        return new self($text, url: $url);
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
