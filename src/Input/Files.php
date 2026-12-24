<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

/**
 * A part of a message: files, and what is written under them.
 */
final readonly class Files
{
    /**
     * @param non-empty-list<File> $files
     */
    public function __construct(
        public array $files,
        public string $caption = '',
    ) {
    }
}
