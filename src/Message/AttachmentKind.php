<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

enum AttachmentKind: string
{
    case Image = 'image';
    case Video = 'video';
    case Audio = 'audio';
    case Document = 'document';
}
