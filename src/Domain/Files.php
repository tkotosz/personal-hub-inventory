<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Files of personal-hub's files service. */
interface Files
{
    /**
     * The bytes of a file; null when there is none, or it is in a folder this service may not read.
     *
     * @throws RuntimeException the files service is down
     */
    public function read(string $fileId): ?string;
}
