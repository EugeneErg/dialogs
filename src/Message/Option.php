<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

use BackedEnum;
use EugeneErg\Dialogs\Contracts\LabelInterface;
use InvalidArgumentException;

use function sprintf;

/**
 * An answer to choose that is known only at run time, from a database for example. The scenario gets it as a Choice.
 */
final readonly class Option implements LabelInterface
{
    /**
     * @param class-string<BackedEnum>|null $enum when it is a case of an enum; from() fills it
     * @param Phrase|null $phrase to be said instead of the label; of() fills it
     */
    public function __construct(
        public string $value,
        public string $label,
        public string|null $enum = null,
        public Phrase|null $phrase = null,
    ) {
        if (trim($label) === '') {
            throw new InvalidArgumentException(sprintf('The answer "%s" has an empty label.', $value));
        }
    }

    /**
     * @param class-string<BackedEnum>|null $enum
     */
    public static function of(string $value, Phrase|string $label, string|null $enum = null): self
    {
        return $label instanceof Phrase
            ? new self($value, $label->key, $enum, $label)
            : new self($value, $label, $enum);
    }

    public static function from(LabelInterface $answer): self
    {
        return match (true) {
            $answer instanceof self => $answer,
            $answer instanceof BackedEnum => self::of((string) $answer->value, $answer->label(), $answer::class),
            default => throw new InvalidArgumentException(
                sprintf('An answer is a case of a backed enum or an Option, not %s.', $answer::class),
            ),
        };
    }

    public function label(): Phrase|string
    {
        return $this->phrase ?? $this->label;
    }
}
