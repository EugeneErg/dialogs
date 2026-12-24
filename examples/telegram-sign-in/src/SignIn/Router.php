<?php

declare(strict_types=1);

namespace Example\SignIn;

use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\RouterInterface;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Routing\Open;

final readonly class Router implements RouterInterface
{
    /**
     * The link https://t.me/bot?start=CODE sends "/start CODE".
     */
    public function command(Incoming $message): Open|null
    {
        return preg_match('~^/start (\\S+)$~', $message->text() ?? '', $match) === 1
            ? new Open(new Confirm($match[1]))
            : null;
    }

    public function reply(ResultInterface $about, Incoming $message): Open|null
    {
        return null;
    }

    /**
     * Anything else may be the code, typed by hand.
     */
    public function other(Incoming $message): Open|null
    {
        $text = $message->text();

        return $text === null ? null : new Open(new Confirm($text));
    }
}
