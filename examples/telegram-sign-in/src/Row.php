<?php

declare(strict_types=1);

namespace Example;

use DateTimeImmutable;

final readonly class Row
{
    /**
     * @param array<string, int|string|null> $values
     */
    public function __construct(private array $values)
    {
    }

    public function string(string $name): string
    {
        return (string) $this->values[$name];
    }

    public function stringOrNull(string $name): string|null
    {
        return $this->values[$name] === null ? null : $this->string($name);
    }

    public function int(string $name): int
    {
        return (int) $this->values[$name];
    }

    public function time(string $name): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $this->string($name));
    }
}
