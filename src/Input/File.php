<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

use EugeneErg\Dialogs\Message\AttachmentKind;

/**
 * A file a person has sent. The content is not here: the application takes it from the messenger by the id.
 */
final readonly class File
{
    /**
     * @param string|null $name as the person says: never use it as a path
     * @param string|null $type MIME, as the person says
     */
    public function __construct(
        public AttachmentKind $kind,
        public string $id,
        public string|null $name = null,
        public string|null $type = null,
        public int|null $size = null,
    ) {
    }
}
