<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Routing;

/**
 * Begin a dialog.
 */
final readonly class Open
{
    /**
     * @param object $start of a scenario; its method sees the message in Turn
     */
    public function __construct(
        public object $start,
        public Mode $mode = Mode::Replace,
    ) {
    }
}
