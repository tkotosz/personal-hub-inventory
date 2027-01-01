<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPicture\Data;

/** The query: a picture by the name visitors know it by, `small` or `large`. */
final readonly class PublicPictureQuery
{
    public function __construct(public string $name, public string $size)
    {
    }
}
