<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\ShowPublicKit\Component\FindPublicKit;
use App\Application\ShowPublicKit\Data\PublicKitQuery;
use App\Domain\NotFound;
use App\Domain\PublicKit;
use App\Domain\PublicKits;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** What visitors ask for that can be no address never reaches the database, which would fail on some of it. */
final class FindPublicKitTest extends TestCase
{
    #[TestWith([''])]
    #[TestWith(['../etc'])]
    #[TestWith(["weekend\0"])]
    #[TestWith(["\xED\xA0\x80"])]
    #[TestWith(["weekend\n"])]
    #[TestWith(['Weekend'])]
    #[TestWith(['aaaaaaaaaabbbbbbbbbbccccccccccddddddddddeeeeeeeeeeffffffffffgggggggggghhhhhhhhhhi'])]
    public function testWhatIsNoAddressIsNotAskedFor(string $slug): void
    {
        self::assertInstanceOf(NotFound::class, new FindPublicKit(self::store())(new PublicKitQuery($slug)));
    }

    public function testAnAddressIs(): void
    {
        try {
            new FindPublicKit(self::store())(new PublicKitQuery('two-nights-2'));
            self::fail('The store was not asked');
        } catch (LogicException $asked) {
            self::assertSame('Asked for two-nights-2', $asked->getMessage());
        }
    }

    private static function store(): PublicKits
    {
        return new class implements PublicKits {
            public function all(): array
            {
                return [];
            }

            public function at(string $slug): ?PublicKit
            {
                throw new LogicException("Asked for $slug");
            }

            public function picture(string $name, string $size): ?string
            {
                return null;
            }
        };
    }
}
