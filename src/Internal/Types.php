<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

/**
 * @internal
 */
final readonly class Types
{
    /**
     * @return list<string> the names of a union; "null" is one of them; empty when there is no type to read
     */
    public static function of(ReflectionType|null $type): array
    {
        if ($type instanceof ReflectionUnionType) {
            return array_values(array_unique(array_merge(...array_map(self::of(...), $type->getTypes()))));
        }

        if (!$type instanceof ReflectionNamedType) {
            return [];
        }

        $name = $type->getName();

        return $type->allowsNull() && $name !== 'null' && $name !== 'mixed' ? [$name, 'null'] : [$name];
    }
}
