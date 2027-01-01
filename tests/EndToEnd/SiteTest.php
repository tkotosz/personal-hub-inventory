<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Application\MakeSitePictures\Data\PictureRound;
use App\Application\MakeSitePictures\Data\PicturesMade;
use App\Application\MakeSitePictures\MakeSitePictures;
use App\Domain\Site;
use App\Tests\Support\Found;
use App\Tests\Support\GivenFiles;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** End to end: a kit put on the owner's site, read by a visitor with its picture, and taken off again. */
final class SiteTest extends TestCase
{
    private const string PHOTO = '{ fileId: "f1", path: "inventory/kits/a.jpg", name: "a.jpg", width: 800, '
        . 'height: 600, outlines: [{ bag: "Seat pack", path: "M1 1L9 9Z" }] }';

    public function testAKitOnTheSite(): void
    {
        $kernel = TestContainer::kernel();
        $kernel->container()->get(GivenFiles::class)->files['f1'] = 'photo';
        $id = self::save($kernel);
        $off = self::ask($kernel, 'admin', "{ inventoryKit(id: \"$id\") { siteSlug site { slug } } }");
        self::assertSame(['siteSlug' => 'weekend', 'site' => null], Found::at($off, 'inventoryKit'));

        $put = self::ask($kernel, 'admin', "mutation { showKitOnSite(input: { kitId: \"$id\" }) { userErrors { code }"
            . ' kit { photos { fileId path name mediaType size title width height outlines { bag path } }'
            . ' siteSlug site { url slug isShown } } } }');
        self::assertSame(['userErrors' => [], 'kit' => [
            'photos' => [[
                'fileId' => 'f1',
                'path' => 'inventory/kits/a.jpg',
                'name' => 'a.jpg',
                'mediaType' => null,
                'size' => null,
                'title' => null,
                'width' => 800,
                'height' => 600,
                'outlines' => [['bag' => 'Seat pack', 'path' => 'M1 1L9 9Z']],
            ]],
            'siteSlug' => 'weekend',
            'site' => ['url' => 'https://example.org/gear/weekend', 'slug' => 'weekend', 'isShown' => true],
        ]], Found::at($put, 'showKitOnSite'));
        self::assertStringContainsString("inventory_kits_on_site 0\n", self::get($kernel, '/metrics')[1]);

        self::assertInstanceOf(
            PicturesMade::class,
            $kernel->container()->get(Pipelines::class)->run(MakeSitePictures::class, new PictureRound()),
        );
        $kit = self::visit($kernel);
        $picture = Found::text($kit, 'photos', 0, 'picture', 'large');
        self::assertStringStartsWith('https://example.org/gear/', $picture);
        $path = substr($picture, strlen('https://example.org'));
        self::assertSame([200, 'large photo'], self::get($kernel, $path));

        self::ask($kernel, 'admin', "mutation { takeKitOffSite(id: \"$id\") { userErrors { code } } }");
        self::assertNull(self::visit($kernel));
        self::assertSame([404, 'Not found'], self::get($kernel, $path));
    }

    public function testAHubWithoutASite(): void
    {
        $kernel = TestContainer::kernel([Site::class => new Site('')]);
        $id = self::save($kernel);

        $put = self::ask($kernel, 'admin', "mutation { showKitOnSite(input: { kitId: \"$id\" })"
            . ' { userErrors { code } } }');

        self::assertSame([['code' => 'NO_SITE']], Found::at($put, 'showKitOnSite', 'userErrors'));
    }

    private static function save(Kernel $kernel): string
    {
        return Found::text(self::ask($kernel, 'admin', 'mutation { saveKit(input: { name: "Weekend", '
            . 'bags: [{ name: "Seat pack" }], groups: [{ name: "Kitchen", lines: [{ name: "Spoon", note: "Old" }] }], '
            . 'photos: [' . self::PHOTO . '] }) { kit { id } } }'), 'saveKit', 'kit', 'id');
    }

    private static function visit(Kernel $kernel): mixed
    {
        return Found::at(self::ask(
            $kernel,
            'public',
            '{ publicKit(slug: "weekend") { name photos { picture { large } } } }',
        ), 'publicKit');
    }

    private static function ask(Kernel $kernel, string $side, string $query): mixed
    {
        $answer = Responses::json($kernel->handle(Requests::json("/graphql/$side", ['query' => $query])));
        self::assertIsArray($answer);
        self::assertArrayNotHasKey('errors', $answer);

        return $answer['data'] ?? null;
    }

    /** @return array{int, string} */
    private static function get(Kernel $kernel, string $path): array
    {
        $answer = $kernel->handle(Requests::get($path));

        return [$answer->getStatusCode(), (string) $answer->getBody()];
    }
}
