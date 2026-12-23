<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

final readonly class Outcome
{
    public function __construct(
        public OutcomeStatus $status,
        public Dialog|null $dialog = null,
    ) {
    }
}
