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
     */
    public function __construct(
        public string $value,
        public string $label,
        public string|null $enum = null,
    ) {
        if (trim($label) === '') {
            throw new InvalidArgumentException(sprintf('The answer "%s" has an empty label.', $value));
        }
    }

    public static function from(LabelInterface $answer): self
    {
        return match (true) {
            $answer instanceof self => $answer,
            $answer instanceof BackedEnum => new self((string) $answer->value, $answer->label(), $answer::class),
            default => throw new InvalidArgumentException(
                sprintf('An answer is a case of a backed enum or an Option, not %s.', $answer::class),
            ),
        };
    }

    public function label(): string
    {
        return $this->label;
    }
}
