<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

/**
 * A part of a message: a contact from the address book.
 */
final readonly class Contact
{
    /**
     * @param string|null $person the id in the messenger of whose contact it is: compare it with Incoming::$person, or
     *                            somebody will give a number of another as their own
     */
    public function __construct(
        public string $phone,
        public string $name = '',
        public string|null $person = null,
    ) {
    }
}
