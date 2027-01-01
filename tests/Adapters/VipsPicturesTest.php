<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Infrastructure\Pictures\VipsPictures;
use PHPUnit\Framework\TestCase;

use function Safe\exec;
use function Safe\file_get_contents;
use function Safe\getimagesizefromstring;
use function Safe\glob;
use function Safe\unlink;

/** Photos made here (gray noise), made smaller with the real vips. */
final class VipsPicturesTest extends TestCase
{
    public function testAPhotoIsUprightAndSaysNothingOfTheCamera(): void
    {
        $jpeg = self::photo(2000, 1000);
        // EXIF goes right after the first two bytes; orientation 6: turned on its side
        $photo = substr($jpeg, 0, 2) . self::exif('Lantern Camera', 6) . substr($jpeg, 2);

        $made = new VipsPictures()->make($photo);

        self::assertNotNull($made);
        self::assertSame([200, 400, 'image/webp'], self::sizeOf($made->small));
        self::assertSame([800, 1600, 'image/webp'], self::sizeOf($made->large));
        self::assertSame([800, 1600], [$made->width, $made->height]);
        foreach ([$made->small, $made->large] as $webp) {
            self::assertStringNotContainsString('Lantern', $webp);
            self::assertStringNotContainsString('EXIF', $webp);
        }
        self::assertSame([], glob(sys_get_temp_dir() . '/site-*'), 'nothing is left behind');
    }

    public function testASmallOneIsNotMadeLarger(): void
    {
        $made = new VipsPictures()->make(self::photo(600, 300));

        self::assertNotNull($made);
        self::assertSame([400, 200, 'image/webp'], self::sizeOf($made->small));
        self::assertSame([600, 300], [$made->width, $made->height]);
    }

    public function testNoPicture(): void
    {
        self::assertNull(new VipsPictures()->make('no picture'));
        self::assertNull(new VipsPictures()->make(''));
        self::assertSame([], glob(sys_get_temp_dir() . '/site-*'));
    }

    private static function photo(int $width, int $height): string
    {
        $file = sys_get_temp_dir() . '/noise-' . bin2hex(random_bytes(4));
        exec("vips gaussnoise $file.v $width $height --mean 128 && vips cast $file.v $file.jpg uchar", $said, $exit);
        self::assertSame(0, $exit);
        $jpeg = file_get_contents("$file.jpg");
        array_map(unlink(...), ["$file.v", "$file.jpg"]);

        return $jpeg;
    }

    /** @return array{int, int, string} */
    private static function sizeOf(string $picture): array
    {
        $size = getimagesizefromstring($picture);

        return [$size[0], $size[1], $size['mime']];
    }

    /** The EXIF segment of a JPEG with a camera and an orientation. */
    private static function exif(string $camera, int $orientation): string
    {
        $camera .= "\0";
        // the header (8), the number of fields (2), two fields of 12, the next directory (4); then the text
        $tiff = "II*\0" . pack('V', 8) . pack('v', 2)
            . pack('vvVV', 0x0110, 2, strlen($camera), 8 + 2 + 2 * 12 + 4)
            . pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            . pack('V', 0) . $camera;

        return "\xFF\xE1" . pack('n', strlen($tiff) + 8) . "Exif\0\0" . $tiff;
    }
}
