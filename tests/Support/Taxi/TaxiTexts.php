<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Taxi;

use DateTimeInterface;
use EugeneErg\Dialogs\Contracts\TextsInterface;
use EugeneErg\Dialogs\Turn;
use OutOfBoundsException;

use function in_array;

final readonly class TaxiTexts implements TextsInterface
{
    private const array TEXTS = [
        'en' => [
            'car.s' => 'A small one',
            'car.b' => 'A big one',
            'extra.seat' => 'With a child seat',
            'taxi.car' => '{name}, which car?',
            'taxi.extra' => 'Anything else?',
            'taxi.here' => 'Are you here?',
            'taxi.ordered' => 'It is coming: {car}',
            'taxi.prices' => 'Prices',
            'taxi.unclear' => 'There is no "{text}"',
        ],
        'ru' => [
            'car.s' => 'Маленькая',
            'car.b' => 'Большая',
            'extra.seat' => 'С детским креслом',
            'taxi.car' => 'Какую машину, {name}?',
            'taxi.extra' => 'Что-нибудь ещё?',
            'taxi.here' => 'Вы здесь?',
            'taxi.ordered' => 'Уже едет: {car}',
            'taxi.prices' => 'Цены',
            'taxi.unclear' => 'У нас нет «{text}»',
        ],
    ];

    /**
     * @param list<string> $missing keys that have been forgotten
     */
    public function __construct(private array $missing = [])
    {
    }

    public function text(string $key, array $params, Turn $turn): string
    {
        $text = in_array($key, $this->missing, true) ? null : self::TEXTS[$turn->language ?? 'en'][$key] ?? null;
        $marks = [];

        foreach ($params as $name => $value) {
            $marks['{' . $name . '}'] = $value instanceof DateTimeInterface ? $value->format('H:i') : (string) $value;
        }

        return strtr($text ?? throw new OutOfBoundsException('No text for ' . $key), $marks);
    }
}
