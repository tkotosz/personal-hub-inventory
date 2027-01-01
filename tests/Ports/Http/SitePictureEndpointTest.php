<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Application\OpenPublicPicture\OpenPublicPicture;
use App\Domain\NotFound;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tkotosz\Container\Container;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\StandIn;

/** The pictures of the owner's site, a stand-in in place of the use case. */
final class SitePictureEndpointTest extends TestCase
{
    private const string NAME = '0123456789abcdef0123456789abcdef';

    public function testAPicture(): void
    {
        $open = StandIn::giving(new OpenedPicture('bytes'));

        $answer = self::get('/gear/' . self::NAME . '/small', $open);

        self::assertEquals(new PublicPictureQuery(self::NAME, 'small'), $open->received());
        self::assertSame([200, 'bytes'], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame('image/webp', $answer->getHeaderLine('content-type'));
        self::assertSame('public, max-age=300', $answer->getHeaderLine('cache-control'));
        self::assertSame('nosniff', $answer->getHeaderLine('x-content-type-options'));
    }

    public function testNone(): void
    {
        $answer = self::get('/gear/' . self::NAME . '/large', StandIn::giving(new NotFound('x', 'No such picture')));

        self::assertSame([404, 'Not found'], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame('no-store', $answer->getHeaderLine('cache-control'));
    }

    private static function get(string $path, StandIn $open): ResponseInterface
    {
        return TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines
                => new Pipelines($c)->with([OpenPublicPicture::class => $open]),
        ])->handle(Requests::get($path));
    }
}
