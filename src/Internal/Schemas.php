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

/**
 * @internal
 */
final readonly class Schemas
{
    /**
     * @param list<string> $inputs the types a step takes
     * @param list<Option> $options
     *
     * @return array<string, mixed>|null null when nothing written can be an answer
     */
    public static function of(array $inputs, array $options): array|null
    {
        $schemas = [];
        $labels = array_map(static fn (Option $option): string => $option->label, $options);

        foreach ($inputs as $input) {
            $schema = match (true) {
                $input === Choice::class, is_a($input, BackedEnum::class, true) => $labels === []
                    ? null
                    : ['type' => 'string', 'enum' => $labels],
                $input === 'int' => ['type' => 'integer'],
                $input === 'float' => ['type' => 'number'],
                $input === DateTimeImmutable::class => [
                    'type' => 'string',
                    'pattern' => '^\\d{4}-\\d{2}-\\d{2}( \\d{2}:\\d{2})?$',
                    'description' => 'A date, with a time if it is asked for: 2026-12-31 or 2026-12-31 18:30',
                ],
                $input === 'string' => ['type' => 'string'],
                is_a($input, ParsedInterface::class, true) => [
                    'type' => 'string',
                    'description' => substr((string) strrchr('\\' . $input, '\\'), 1),
                ],
                default => null,
            };

            if ($schema !== null && !in_array($schema, $schemas, true)) {
                $schemas[] = $schema;
            }
        }

        return count($schemas) > 1 ? ['anyOf' => $schemas] : $schemas[0] ?? null;
    }
}
