<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

use EugeneErg\Dialogs\Contracts\LabelInterface;
use InvalidArgumentException;

use function sprintf;

/**
 * What is said to a person, with nothing of any messenger in it.
 */
final readonly class Message
{
    /**
     * @param list<Option> $options
     */
    private function __construct(
        public string $text,
        public array $options = [],
    ) {
        if (trim($text) === '') {
            throw new InvalidArgumentException('A message must have a text.');
        }
    }

    public static function text(string $text): self
    {
        return new self($text);
    }

    /**
     * Answers to choose from. The labels must differ: a person may write one instead of pressing it.
     */
    public function choices(LabelInterface ...$answers): self
    {
        $options = $this->options;
        $labels = [];

        foreach ($answers as $answer) {
            $options[] = Option::from($answer);
        }

        foreach ($options as $option) {
            $label = mb_strtolower(trim($option->label));

            if (isset($labels[$label])) {
                throw new InvalidArgumentException(sprintf('Two answers have the same label "%s".', $option->label));
            }

            $labels[$label] = true;
        }

        return new self($this->text, $options);
    }

    /**
     * The same message with a remark before it.
     */
    public function withNote(string $note): self
    {
        return $note === '' ? $this : new self($note . "\n\n" . $this->text, $this->options);
    }
}
