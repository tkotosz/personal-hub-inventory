<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidInput;
use App\Domain\KitSlug;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** What the address of a kit on the owner's site may be called, and what it is called at first. */
final class KitSlugTest extends TestCase
{
    #[TestWith(['weekend-by-bike'])]
    #[TestWith(['7'])]
    public function testAnAddress(string $slug): void
    {
        $made = KitSlug::from($slug);

        self::assertInstanceOf(KitSlug::class, $made);
        self::assertSame($slug, $made->asString());
    }

    #[TestWith([''])]
    #[TestWith(['Weekend'])]
    #[TestWith(['a--b'])]
    #[TestWith(['-a'])]
    #[TestWith(['a/b'])]
    #[TestWith(["a\n"])]
    public function testNone(string $slug): void
    {
        self::assertInstanceOf(InvalidInput::class, KitSlug::from($slug));
    }

    public function testItIsAtMost80Long(): void
    {
        self::assertInstanceOf(KitSlug::class, KitSlug::from(str_repeat('a', 80)));
        self::assertInstanceOf(InvalidInput::class, KitSlug::from(str_repeat('a', 81)));
    }

    #[TestWith(['Weekend by bike', 'weekend-by-bike'])]
    #[TestWith(['  Øre & Ärger: “light”! ', 'ore-arger-light'])]
    #[TestWith(["The owl's kit", 'the-owls-kit'])]
    #[TestWith(['???', 'kit'])]
    public function testFromAName(string $name, string $slug): void
    {
        self::assertSame($slug, KitSlug::suggested($name)->asString());
    }

    public function testALongNameHasRoomForANumber(): void
    {
        $slug = KitSlug::suggested(str_repeat('long ', 30))->numbered(12);

        self::assertInstanceOf(KitSlug::class, KitSlug::from($slug->asString()));
        self::assertStringEndsWith('long-12', $slug->asString());
    }
}
