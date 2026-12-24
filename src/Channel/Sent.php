<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Channel;

final readonly class Sent
{
    /**
     * @param string $id of the message in the messenger: a reply to it brings the same
     */
    public function __construct(public string $id)
    {
    }
}
