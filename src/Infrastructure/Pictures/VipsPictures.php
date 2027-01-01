<?php

declare(strict_types=1);

namespace App\Infrastructure\Pictures;

use App\Domain\MadePicture;
use App\Domain\PictureMaker;
use RuntimeException;

use function Safe\exec;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\getimagesizefromstring;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * Pictures made with vips, in the service's image: upright, never larger than the photo, in the web's colors, and
 * without what a camera writes into a photo (the place, the time, its name).
 */
final readonly class VipsPictures implements PictureMaker
{
    public function make(string $photo): ?MadePicture
    {
        $file = tempnam(sys_get_temp_dir(), 'site-');
        file_put_contents($file, $photo);
        try {
            $large = self::smaller($file, MadePicture::LARGE);
            $small = $large === null ? null : self::smaller($file, MadePicture::SMALL);
        } finally {
            unlink($file);
        }
        if ($large === null || $small === null) {
            return null;
        }
        $size = getimagesizefromstring($large);

        return new MadePicture($small, $large, $size[0], $size[1]);
    }

    /** As WebP, its longest side at most so many pixels; null when vips can't read the file. */
    private static function smaller(string $file, int $side): ?string
    {
        $made = "$file.webp";
        $command = implode(' ', array_map(escapeshellarg(...), [
            'timeout', '60', 'vips', 'thumbnail', $file, "{$made}[Q=80,keep=none]", (string) $side,
            '--height', (string) $side, '--size', 'down', '--export-profile', 'srgb',
        ]));
        exec("$command 2>/dev/null", $said, $exit);
        if ($exit === 127) {
            throw new RuntimeException('vips is not installed');
        }
        if (!is_file($made)) {
            return null;
        }
        $webp = file_get_contents($made);
        unlink($made);

        return $exit === 0 ? $webp : null;
    }
}
