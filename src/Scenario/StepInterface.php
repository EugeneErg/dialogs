<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Scenario;

use JsonSerializable;

/**
 * What is said to a person, and what the dialog then waits on. It has the data only: how it looks in a messenger is up
 * to ChannelInterface.
 */
interface StepInterface extends JsonSerializable
{
    /**
     * @param array<string, mixed> $data of jsonSerialize()
     */
    public static function fromArray(array $data): self;

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array;
}
