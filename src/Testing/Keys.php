<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use DateTimeInterface;
use EugeneErg\Dialogs\Contracts\TextsInterface;
use EugeneErg\Dialogs\Turn;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Says the key and the params instead of a text: 'pizza.size', 'pizza.ready {"minutes":20}'. A test of a scenario does not
 * depend on the words then.
 */
final readonly class Keys implements TextsInterface
{
    public function text(string $key, array $params, Turn $turn): string
    {
        $params = array_map(
            static fn (mixed $value): mixed => $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value,
            $params,
        );

        return $params === []
            ? $key
            : $key . ' ' . json_encode($params, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
}
