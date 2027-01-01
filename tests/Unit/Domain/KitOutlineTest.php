<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidInput;
use App\Domain\KitOutline;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** The outlines of bags on a photo: what is drawn into a page for anyone, so only numbers and four letters. */
final class KitOutlineTest extends TestCase
{
    #[TestWith(['M376 342C369 342 359 349 354 354Z'])]
    #[TestWith(['M376.5,342.25 L10,10 C1,2 3,4 5,6 Z'])]
    #[TestWith(['M0 0L-3 4Z'])]
    public function testAPath(string $path): void
    {
        $outline = KitOutline::from('Seat pack', " $path\n", []);

        self::assertInstanceOf(KitOutline::class, $outline);
        self::assertSame($path, $outline->path);
    }

    #[TestWith([''])]
    #[TestWith(['M1 1Z'])]
    #[TestWith(['M1 1L2 2'])]
    #[TestWith(['M1 1l2 2Z'])]
    #[TestWith(['M1 1L2 2ZM3 3L4 4Z'])]
    #[TestWith(['M1 1L2 2Z"><script>'])]
    #[TestWith(['M1 1L1234567 2Z'])]
    public function testNone(string $path): void
    {
        $outline = KitOutline::from('Seat pack', $path, ['path']);

        self::assertInstanceOf(InvalidInput::class, $outline);
        self::assertSame(['INVALID_OUTLINE', ['path']], [$outline->code, $outline->path]);
    }

    public function testALongOne(): void
    {
        $path = static fn (int $points): string => 'M1 1' . str_repeat('L2 2', $points) . 'Z';

        self::assertInstanceOf(KitOutline::class, KitOutline::from('Bag', $path(2498), []));
        self::assertInstanceOf(InvalidInput::class, KitOutline::from('Bag', $path(2500), []));
    }

    public function testWhetherItIsOnThePhoto(): void
    {
        $outline = KitOutline::from('Bag', 'M-50 0L880 660Z', []);

        self::assertInstanceOf(KitOutline::class, $outline);
        self::assertTrue($outline->isWithin(800, 600));
        self::assertFalse($outline->isWithin(790, 600));
        self::assertFalse($outline->isWithin(600, 800));
    }
}
