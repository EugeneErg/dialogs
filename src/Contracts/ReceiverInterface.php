<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Exceptions\ForgedRequestException;
use EugeneErg\Dialogs\Incoming;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Reads the webhook of one messenger.
 */
interface ReceiverInterface
{
    /**
     * @return list<Incoming> one request may bring several events, or nothing that dialogs could take
     *
     * @throws ForgedRequestException when it is not the messenger who has sent it
     */
    public function read(ServerRequestInterface $request): array;
}
