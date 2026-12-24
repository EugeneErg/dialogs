<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Album;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Files;

#[Scenario('claim')]
final readonly class ClaimScenario
{
    public function start(ClaimStart $start): AskPlate
    {
        return new AskPlate();
    }

    public function plate(AskPlate $step, Files $files): AskStory
    {
        return new AskStory($files->files[0]->id);
    }

    public function story(AskStory $step, string $text): AskPhotos
    {
        return new AskPhotos($step->plate);
    }

    public function photos(AskPhotos $step, Files $files): AskPhotos
    {
        return new AskPhotos($step->plate, [...$step->photos, $files->files[0]->id]);
    }

    public function done(AskPhotos $step, string $text): ClaimMade
    {
        return new ClaimMade($step->plate, $step->photos);
    }
}
