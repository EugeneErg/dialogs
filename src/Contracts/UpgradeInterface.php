<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

/**
 * A step, a start, a result or an object in them whose fields have changed in more than a new field with a default.
 */
interface UpgradeInterface
{
    /**
     * Makes the stored data suit the constructor. It is called every time the data is read, so it also gets the data of
     * the present version, and must leave it as it is.
     *
     * @param array<string, mixed> $data by the names of fields; dates and enums are still strings and numbers
     *
     * @return array<string, mixed>
     */
    public static function upgrade(array $data): array;
}
