<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\IncomingMessage;
use EugeneErg\Dialogs\RouterInterface;
use EugeneErg\Dialogs\Start;

final readonly class PizzaRouter implements RouterInterface
{
    public function command(IncomingMessage $message): Start|null
    {
        return match ($message->text) {
            '/order' => new Start('pizza', ['source' => 'command']),
            '/more' => new Start('pizza', parallel: true),
            '/cancel' => new Start('support'),
            '/record' => new Start('record'),
            '/loop' => new Start('loop'),
            default => null,
        };
    }

    public function fallback(IncomingMessage $message): Start|null
    {
        return $message->text === 'pizza' ? new Start('pizza') : null;
    }
}
