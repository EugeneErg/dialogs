<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use EugeneErg\Dialogs\Attributes\Items;
use EugeneErg\Dialogs\Attributes\Sensitive;
use EugeneErg\Dialogs\Contracts\UpgradeInterface;
use EugeneErg\Dialogs\Exceptions\DataException;
use ReflectionClass;
use ReflectionParameter;
use Throwable;

use function array_key_exists;
use function count;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_object;
use function is_string;
use function sprintf;

/**
 * Turns the objects of an application into JSON and back. What an object is made of is what its constructor takes.
 *
 * @internal
 */
final readonly class Records
{
    private const array SCALARS = ['string', 'int', 'float', 'bool'];

    /**
     * What of the class would not come back from a storage.
     *
     * @param list<string> $seen
     *
     * @return list<string>
     */
    public static function problems(string $class, array $seen = []): array
    {
        if (!class_exists($class)) {
            return [sprintf('%s is not a class', $class)];
        }

        $reflection = new ReflectionClass($class);

        if (!$reflection->isInstantiable()) {
            return [sprintf('%s cannot be created', $class)];
        }

        if (in_array($class, $seen, true)) {
            return [];
        }

        $seen[] = $class;
        $problems = [];
        $parameters = [];

        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $parameters[] = $parameter->getName();
            $where = sprintf('%s::$%s', $class, $parameter->getName());

            if (!$reflection->hasProperty($parameter->getName()) || $parameter->isVariadic()) {
                $problems[] = sprintf('%s has no property to be read from', $where);

                continue;
            }

            array_push($problems, ...self::typeProblems($parameter, $where, $seen));
        }

        foreach ($reflection->getProperties() as $property) {
            if (!$property->isStatic() && !in_array($property->getName(), $parameters, true)) {
                $problems[] = sprintf('%s::$%s is not in the constructor and would be lost', $class, $property->getName());
            }
        }

        return $problems;
    }

    /**
     * Fields that must not outlive the dialog.
     *
     * @param class-string $class
     *
     * @return list<string>
     */
    public static function sensitive(string $class): array
    {
        $names = [];

        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            if ($parameter->getAttributes(Sensitive::class) !== []) {
                $names[] = $parameter->getName();
            }
        }

        return $names;
    }

    /**
     * Fields that cannot be left out.
     *
     * @param class-string $class
     *
     * @return list<string>
     */
    public static function unforgettable(string $class): array
    {
        $names = [];

        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $isSensitive = in_array($parameter->getName(), self::sensitive($class), true);

            if ($isSensitive && !$parameter->isDefaultValueAvailable() && !$parameter->allowsNull()) {
                $names[] = $parameter->getName();
            }
        }

        return $names;
    }

    /**
     * What may be kept when the dialog is over.
     *
     * @return array<string, mixed>
     */
    public static function dumpKept(object $object): array
    {
        $data = self::dump($object);

        foreach ((new ReflectionClass($object))->getConstructor()?->getParameters() ?? [] as $parameter) {
            if (!in_array($parameter->getName(), self::sensitive($object::class), true)) {
                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                unset($data[$parameter->getName()]);
            } else {
                $data[$parameter->getName()] = null;
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function dump(object $object): array
    {
        $reflection = new ReflectionClass($object);
        $data = [];

        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();
            $value = $reflection->getProperty($name)->getValue($object);
            $where = sprintf('%s::$%s', $object::class, $name);

            if (is_object($value) && !in_array($value::class, self::typesOf($parameter), true)) {
                throw new DataException(sprintf('%s holds %s, which would come back as its parent.', $where, $value::class));
            }

            $data[$name] = self::dumpValue($value, self::itemsOf($parameter), $where);
        }

        return $data;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @param array<mixed> $data
     *
     * @return T
     */
    public static function make(string $class, array $data): object
    {
        $reflection = new ReflectionClass($class);
        $arguments = [];

        if (is_a($class, UpgradeInterface::class, true)) {
            $data = self::upgrade($class, $data);
        }

        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();
            $where = sprintf('%s::$%s', $class, $name);

            if (array_key_exists($name, $data)) {
                $arguments[$name] = self::makeValue($data[$name], $parameter, $where);
            } elseif (!$parameter->isDefaultValueAvailable()) {
                throw new DataException(sprintf('%s is not in the stored data and has no default.', $where));
            }
        }

        try {
            return $reflection->newInstanceArgs($arguments);
        } catch (Throwable $exception) {
            throw new DataException(
                sprintf('%s does not accept its stored data: %s', $class, $exception->getMessage()),
                previous: $exception,
            );
        }
    }

    /**
     * @param class-string<UpgradeInterface> $class
     * @param array<mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function upgrade(string $class, array $data): array
    {
        $fields = [];

        foreach ($data as $name => $value) {
            $fields[(string) $name] = $value;
        }

        try {
            return $class::upgrade($fields);
        } catch (Throwable $exception) {
            throw new DataException(
                sprintf('%s cannot upgrade its stored data: %s', $class, $exception->getMessage()),
                previous: $exception,
            );
        }
    }

    /**
     * @param list<string> $seen
     *
     * @return list<string>
     */
    private static function typeProblems(ReflectionParameter $parameter, string $where, array $seen): array
    {
        $types = self::typesOf($parameter);

        if ($types === []) {
            return [sprintf('%s has no type to be read by', $where)];
        }

        if (array_diff($types, self::SCALARS) === []) {
            return [];
        }

        if (count($types) > 1) {
            return [sprintf('%s: a union of anything but scalars cannot be read back', $where)];
        }

        if ($types[0] === 'array') {
            $items = self::itemsOf($parameter);

            return $items === null ? [] : self::classProblems($items, $where, $seen);
        }

        return self::classProblems($types[0], $where, $seen);
    }

    /**
     * @param list<string> $seen
     *
     * @return list<string>
     */
    private static function classProblems(string $type, string $where, array $seen): array
    {
        if ($type === DateTimeImmutable::class || is_a($type, BackedEnum::class, true)) {
            return [];
        }

        if (class_exists($type) && self::sensitive($type) !== []) {
            return [sprintf('%s: say Sensitive here, not inside %s', $where, $type)];
        }

        return class_exists($type) && (new ReflectionClass($type))->isUserDefined()
            ? self::problems($type, $seen)
            : [sprintf('%s: %s cannot be stored', $where, $type)];
    }

    /**
     * @return list<string> without null
     */
    private static function typesOf(ReflectionParameter $parameter): array
    {
        return array_values(array_map(
            static fn (string $type): string => $type === 'self'
                ? $parameter->getDeclaringClass()?->getName() ?? $type
                : $type,
            array_diff(Types::of($parameter->getType()), ['null']),
        ));
    }

    private static function itemsOf(ReflectionParameter $parameter): string|null
    {
        return ($parameter->getAttributes(Items::class)[0] ?? null)?->newInstance()->class;
    }

    private static function dumpValue(mixed $value, string|null $items, string $where): mixed
    {
        return match (true) {
            $value === null, is_string($value), is_int($value), is_bool($value) => $value,
            is_float($value) => is_finite($value)
                ? $value
                : throw new DataException(sprintf('%s: %s cannot be stored.', $where, $value)),
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeImmutable => $value->format('Y-m-d\\TH:i:s.uP') . '[' . $value->getTimezone()->getName() . ']',
            is_array($value) => array_map(
                static fn (mixed $item): mixed => is_object($item) && $items !== $item::class
                    ? throw new DataException(sprintf('%s holds %s: say it by the attribute Items.', $where, $item::class))
                    : self::dumpValue($item, $items, $where),
                $value,
            ),
            is_object($value) => self::dump($value),
            default => throw new DataException(sprintf('%s: %s cannot be stored.', $where, get_debug_type($value))),
        };
    }

    private static function makeValue(mixed $value, ReflectionParameter $parameter, string $where): mixed
    {
        $items = self::itemsOf($parameter);

        if ($items !== null && is_array($value)) {
            return array_map(static fn (mixed $item): mixed => self::makeItem($item, $items, $where), $value);
        }

        $type = self::typesOf($parameter)[0] ?? '';

        return class_exists($type) ? self::makeItem($value, $type, $where) : $value;
    }

    private static function makeItem(mixed $value, string $class, string $where): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_a($class, BackedEnum::class, true)) {
            return (is_int($value) || is_string($value) ? $class::tryFrom($value) : null)
                ?? throw new DataException(sprintf('%s: %s has no such case any more.', $where, $class));
        }

        if ($class === DateTimeImmutable::class && is_string($value)) {
            return self::makeTime($value, $where);
        }

        return is_array($value) && class_exists($class)
            ? self::make($class, $value)
            : throw new DataException(sprintf('%s: the stored data is not %s.', $where, $class));
    }

    /**
     * The offset tells the moment, the name of the zone its future: "in a month" may be after a change of the clocks.
     */
    private static function makeTime(string $value, string $where): DateTimeImmutable
    {
        try {
            return preg_match('~^([^\\[]+)\\[([^\\]]+)]$~', $value, $match) === 1
                ? (new DateTimeImmutable($match[1]))->setTimezone(new DateTimeZone($match[2]))
                : throw new DataException('no time zone');
        } catch (Throwable $exception) {
            throw new DataException(sprintf('%s: "%s" is not a time.', $where, $value), previous: $exception);
        }
    }
}
