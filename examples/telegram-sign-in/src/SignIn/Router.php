<?php

declare(strict_types=1);

namespace Example\SignIn;

use EugeneErg\Dialogs\IncomingMessage;
use EugeneErg\Dialogs\RouterInterface;
use EugeneErg\Dialogs\Start;

final readonly class Router implements RouterInterface
{
    /**
     * The link https://t.me/bot?start=CODE sends "/start CODE".
     */
    public function command(IncomingMessage $message): Start|null
    {
        return preg_match('~^/start (\\S+)$~', $message->text ?? '', $match) === 1
            ? new Start('sign-in', ['code' => $match[1]])
            : null;
    }

    /**
     * Anything else may be the code, typed by hand.
     */
    public function fallback(IncomingMessage $message): Start|null
    {
        return $message->text === null ? null : new Start('sign-in', ['code' => $message->text]);
    }
}
