<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** The pictures of the kits on the owner's site: each is made once for a file, after the copy it is in. Can be down: throws. */
interface SitePictures
{
    /**
     * Those to make: never tried, or last tried a day ago or more.
     *
     * @return list<WaitingPicture>
     * @throws RuntimeException
     */
    public function waiting(int $most, DateTimeImmutable $now): array;

    /**
     * Keeps one that was made, unless it was taken off the site in the meantime.
     *
     * @throws RuntimeException
     */
    public function keep(string $name, MadePicture $picture): void;

    /**
     * Nothing could be made of its file: it waits for a day.
     *
     * @throws RuntimeException
     */
    public function giveUp(string $name, DateTimeImmutable $now): void;

    /**
     * Its file is another one now, or gone: what was made of it is gone at once, and waits to be made again.
     *
     * @throws RuntimeException
     */
    public function forget(string $fileId): void;
}
