<?php

declare(strict_types=1);

namespace App\Presentation\Http\Site;

use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Application\OpenPublicPicture\OpenPublicPicture;
use App\Domain\NotFound;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /gear/{name}/{size}: a picture of a kit on the owner's site, small or large; the only address reached from
 * outside. Browsers and the proxy keep one for five minutes at most: what the owner takes away is gone everywhere then.
 */
final readonly class SitePictureEndpoint
{
    public function __construct(private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Site picture endpoint')
            ->pipe(Route::get('/gear/{name}/{size}'))
            ->pipe(static fn (Matched $matched): PublicPictureQuery => new PublicPictureQuery(
                $matched->params['name'],
                $matched->params['size'],
            ))
            ->pipe(OpenPublicPicture::class)
            ->pipe(fn (OpenedPicture $picture): ResponseInterface => self::with(
                $this->respond->text(200, $picture->bytes),
                'image/webp',
                'public, max-age=300',
            ))
            // the same for one that never was, and one that was taken off
            ->pipeError(fn (NotFound $none): ResponseInterface => self::with(
                $this->respond->text(404, 'Not found'),
                'text/plain; charset=utf-8',
                'no-store',
            ));
    }

    private static function with(ResponseInterface $response, string $type, string $cache): ResponseInterface
    {
        return $response
            ->withHeader('content-type', $type)
            ->withHeader('cache-control', $cache)
            ->withHeader('x-content-type-options', 'nosniff')
            ->withHeader('referrer-policy', 'no-referrer')
            ->withHeader('content-security-policy', "default-src 'none'; frame-ancestors 'none'; sandbox")
            ->withHeader('cross-origin-resource-policy', 'same-origin');
    }
}
