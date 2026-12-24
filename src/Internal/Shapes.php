<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use BackedEnum;
use DateTimeImmutable;
use EugeneErg\Dialogs\Attributes\Items;
use ReflectionClass;
use ReflectionParameter;

use function count;
use function in_array;
use function is_array;
use function is_string;

/**
 * What the stored data of a class looks like, in JSON, and examples of such data. By them the next version of an
 * application is checked against the dialogs of the previous ones.
 *
 * @internal
 */
final readonly class Shapes
{
    /**
     * @param class-string $class
     * @param list<class-string> $seen a class may hold itself
     *
     * @return array<string, mixed> by the fields; an empty list is any array
     */
    public static function of(string $class, array $seen = []): array
    {
        $fields = [];

        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $types = array_values(array_diff(Types::of($parameter->getType()), ['null']));
            $fields[$parameter->getName()] = [
                'type' => self::typeOf($parameter, $types, [...$seen, $class]),
                ...($parameter->allowsNull() ? ['null' => true] : []),
            ];
        }

        return $fields;
    }

    /**
     * Enough to meet every type and every case of an enum once.
     *
     * @param array<mixed> $shape
     *
     * @return non-empty-list<array<mixed>>
     */
    public static function samples(array $shape): array
    {
        $values = [];
        $count = 1;

        foreach ($shape as $field => $description) {
            $type = is_array($description) ? $description['type'] ?? null : null;
            $values[$field] = self::values($type);

            if (is_array($description) && ($description['null'] ?? false) === true) {
                $values[$field][] = null;
            }

            $count = max($count, count($values[$field]));
        }

        $samples = [];

        for ($number = 0; $number < $count; ++$number) {
            $samples[] = array_map(
                static fn (array $options): mixed => $options[$number % max(1, count($options))] ?? null,
                $values,
            );
        }

        return $samples;
    }

    /**
     * @param list<string> $types
     * @param list<class-string> $seen
     */
    private static function typeOf(ReflectionParameter $parameter, array $types, array $seen): mixed
    {
        if (array_diff($types, ['string', 'int', 'float', 'bool']) === []) {
            sort($types);

            return implode('|', $types);
        }

        if ($types[0] !== 'array') {
            $class = $types[0] === 'self' ? $parameter->getDeclaringClass()?->getName() ?? '' : $types[0];

            return self::classOf($class, $seen);
        }

        $items = ($parameter->getAttributes(Items::class)[0] ?? null)?->newInstance()->class;

        return $items === null ? 'array' : ['list' => self::classOf($items, $seen)];
    }

    /**
     * @param list<class-string> $seen
     */
    private static function classOf(string $class, array $seen): mixed
    {
        if (is_a($class, BackedEnum::class, true)) {
            return ['enum' => array_map(static fn (BackedEnum $case): int|string => $case->value, $class::cases())];
        }

        if ($class === DateTimeImmutable::class || !class_exists($class)) {
            return 'time';
        }

        return in_array($class, $seen, true) ? 'the same' : ['object' => self::of($class, $seen)];
    }

    /**
     * @return non-empty-list<mixed>
     */
    private static function values(mixed $type): array
    {
        if (is_string($type)) {
            return match ($type) {
                'array' => [[]],
                'time' => ['2026-01-01T00:00:00.000000+00:00[UTC]'],
                'the same' => [null],
                default => array_map(static fn (string $scalar): bool|float|int|string => match ($scalar) {
                    'int' => 1,
                    'float' => 1.5,
                    'bool' => true,
                    default => 'text',
                }, explode('|', $type)),
            };
        }

        if (is_array($type) && is_array($type['enum'] ?? null) && $type['enum'] !== []) {
            return array_values($type['enum']);
        }

        if (is_array($type) && is_array($type['object'] ?? null)) {
            return self::samples($type['object']);
        }

        return is_array($type) && isset($type['list'])
            ? [array_values(array_filter(self::values($type['list']), static fn (mixed $item): bool => $item !== null))]
            : [null];
    }
}
