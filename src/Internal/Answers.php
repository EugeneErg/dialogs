<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use BackedEnum;
use DateTimeImmutable;
use EugeneErg\Dialogs\Contracts\ParsedInterface;
use EugeneErg\Dialogs\Input\Choice;
use EugeneErg\Dialogs\Message\Option;

use function count;
use function in_array;

use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_INT;

/**
 * Makes an answer of the type a scenario waits for out of what a person has sent.
 *
 * @internal
 */
final readonly class Answers
{
    private const array DATES = ['!Y-m-d', '!Y-m-d H:i', '!d.m.Y', '!d.m.Y H:i'];

    /**
     * @return class-string the type of the answer the option gives
     */
    public static function typeOf(Option $option): string
    {
        return $option->enum ?? Choice::class;
    }

    public static function fromOption(Option $option): BackedEnum|Choice
    {
        return $option->enum === null ? new Choice($option->value) : self::makeCase($option->enum, $option->value);
    }

    /**
     * A label or a number of an option first, then what can be read, and any text at last.
     *
     * @param list<string> $inputs the types the scenario takes at the step
     * @param list<Option> $options
     *
     * @return array{string, float|int|object|string}|null the type and the answer
     */
    public static function fromText(string $text, array $inputs, array $options): array|null
    {
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        $option = self::findOption($text, $options);

        if ($option !== null && in_array(self::typeOf($option), $inputs, true)) {
            return [self::typeOf($option), self::fromOption($option)];
        }

        foreach ($inputs as $input) {
            $parsed = is_a($input, ParsedInterface::class, true) ? $input::parse($text) : null;

            if ($parsed !== null) {
                return [$input, $parsed];
            }
        }

        foreach (['int', 'float', DateTimeImmutable::class, 'string'] as $type) {
            $value = in_array($type, $inputs, true) ? self::read($type, $text) : null;

            if ($value !== null) {
                return [$type, $value];
            }
        }

        return null;
    }

    /**
     * @param list<Option> $options
     */
    public static function findOption(string $text, array $options): Option|null
    {
        foreach ($options as $option) {
            if (mb_strtolower(trim($option->label)) === mb_strtolower($text)) {
                return $option;
            }
        }

        return preg_match('~^[1-9]\\d{0,3}$~', $text) === 1 ? $options[(int) $text - 1] ?? null : null;
    }

    /**
     * The one the person has seen, among those of now. Its words could be changed since then, or be said in another
     * language: for a phrase the value is enough, when it is the only one with such a value.
     *
     * @param list<Option> $options not translated
     * @param list<Option> $translated the same
     */
    public static function findSeen(Option $seen, array $options, array $translated): Option|null
    {
        foreach ($translated as $option) {
            if ($option->value === $seen->value && $option->label === $seen->label) {
                return $option;
            }
        }

        $same = array_values(array_filter(
            $options,
            static fn (Option $option): bool => $option->value === $seen->value,
        ));

        return count($same) === 1 && $same[0]->phrase !== null ? $same[0] : null;
    }

    private static function read(string $type, string $text): DateTimeImmutable|float|int|string|null
    {
        return match ($type) {
            'int' => filter_var($text, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
            'float' => preg_match('~^[+-]?\\d+([.,]\\d+)?$~', $text) === 1 ? (float) str_replace(',', '.', $text) : null,
            'string' => $text,
            default => self::readDate($text),
        };
    }

    private static function readDate(string $text): DateTimeImmutable|null
    {
        foreach (self::DATES as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $text);

            // 31.02 would become the 3rd of March
            if ($date !== false && $date->format(substr($format, 1)) === $text) {
                return $date;
            }
        }

        return null;
    }

    /**
     * @param class-string<BackedEnum> $enum
     */
    private static function makeCase(string $enum, string $value): BackedEnum
    {
        foreach ($enum::cases() as $case) {
            if ((string) $case->value === $value) {
                return $case;
            }
        }

        return $enum::from($value);
    }
}
