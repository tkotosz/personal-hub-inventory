<?php

declare(strict_types=1);

namespace App\Application\MakeSitePictures\Component;

use App\Application\MakeSitePictures\Data\PictureRound;
use App\Application\MakeSitePictures\Data\PicturesMade;
use App\Application\Shared\OwnerClock;
use App\Domain\Files;
use App\Domain\PictureMaker;
use App\Domain\SitePictures;

/**
 * Each missing picture made from its file, a few a round, as the worker does nothing else meanwhile. A file that is not
 * there or is no picture is tried again after a day. The files service can be down: that throws, and the next round
 * goes on.
 */
final readonly class MakeWaiting
{
    /** A photo of a phone takes about a second. */
    private const int A_ROUND = 20;

    public function __construct(
        private SitePictures $pictures,
        private Files $files,
        private PictureMaker $maker,
        private OwnerClock $clock,
    ) {
    }

    public function __invoke(PictureRound $round): PicturesMade
    {
        $count = 0;
        $unreadable = [];
        foreach ($this->pictures->waiting(self::A_ROUND, $this->clock->now()) as $waiting) {
            $photo = $this->files->read($waiting->fileId);
            $made = $photo === null ? null : $this->maker->make($photo);
            if ($made === null) {
                $this->pictures->giveUp($waiting->name, $this->clock->now());
                $unreadable[] = $waiting->fileId;
            } else {
                $this->pictures->keep($waiting->name, $made);
                ++$count;
            }
        }

        return new PicturesMade($count, $unreadable);
    }
}
