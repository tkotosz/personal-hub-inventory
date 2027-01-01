<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ListPublicKits\Data\PublicKitsQuery;
use App\Application\ListPublicKits\ListPublicKits;
use App\Application\ShowPublicKit\Data\PublicKitQuery;
use App\Application\ShowPublicKit\ShowPublicKit;
use App\Domain\NotFound;
use App\Domain\PublicKit;
use App\Domain\Site;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The public GraphQL subgraph (`schema/public.graphql`). Its answers are the copies as they were made (`KitCopies`),
 * with their address and those of their pictures.
 */
final class PublicSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines, private readonly Site $site)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/public.graphql'),
            resolvers: [
                'Query.publicKits' => fn (): array => $this->kits(),
                'Query.publicKit' => fn (mixed $root, array $args): ?array => $this->kit($args['slug'] ?? null),
                'PublicKitPicture.small' => fn (mixed $picture): string
                    => $this->site->smallPicture(self::name($picture)),
                'PublicKitPicture.large' => fn (mixed $picture): string
                    => $this->site->largePicture(self::name($picture)),
            ],
        );
    }

    /** @return list<array<array-key, mixed>> */
    private function kits(): array
    {
        $list = $this->pipelines->run(ListPublicKits::class, new PublicKitsQuery());
        if ($list instanceof BrokenPipe) {
            throw new RuntimeException('The kits could not be read', 0, $list->exception);
        }

        return array_map(self::shape(...), $list->kits);
    }

    /** @return ?array<array-key, mixed> */
    private function kit(mixed $slug): ?array
    {
        $kit = $this->pipelines->run(ShowPublicKit::class, new PublicKitQuery(is_string($slug) ? $slug : ''));

        return match (true) {
            $kit instanceof PublicKit => self::shape($kit),
            $kit instanceof NotFound => null,
            $kit instanceof BrokenPipe => throw new RuntimeException('The kit could not be read', 0, $kit->exception),
        };
    }

    /** @return array<array-key, mixed> */
    private static function shape(PublicKit $kit): array
    {
        return ['slug' => $kit->slug, ...$kit->content];
    }

    private static function name(mixed $picture): string
    {
        return is_array($picture) && is_string($picture['name'] ?? null)
            ? $picture['name']
            : throw new RuntimeException('A picture has no name');
    }
}
