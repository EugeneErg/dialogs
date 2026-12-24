<?php

declare(strict_types=1);

namespace Example\SignIn;

use EugeneErg\Dialogs\Attributes\ExactAnswer;
use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Attributes\Sensitive;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Span;

/**
 * The code lives for ten minutes, and so does the question.
 */
#[Step('sign-in.consent')]
#[ExactAnswer]
#[RemindAfter('PT10M')]
final readonly class AskConsent implements StepInterface
{
    public function __construct(
        #[Sensitive]
        public string $code,
        public string $site,
        public string $origin,
    ) {
    }

    public function message(): Message
    {
        return Message::text('Sign in to ', Span::bold($this->site), '?')
            ->paragraph('From: ' . $this->origin)
            ->paragraph('If it was not you who opened the site just now, or somebody asked you to send this, press "No".')
            ->choices(...Consent::cases());
    }
}
