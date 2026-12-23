<?php

declare(strict_types=1);

namespace Example;

use DateTimeImmutable;

use const JSON_THROW_ON_ERROR;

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

    public function time(string $name): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $this->string($name));
    }

    /**
     * @return array<string, mixed>
     */
    public function json(string $name): array
    {
        /** @var array<string, mixed> */
        return json_decode($this->string($name), true, flags: JSON_THROW_ON_ERROR);
    }
}
