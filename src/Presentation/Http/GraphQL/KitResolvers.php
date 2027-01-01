<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AddToKit\AddToKit;
use App\Application\AddToKit\Data\KitAddition;
use App\Application\DeleteKit\Data\KitDeletion;
use App\Application\DeleteKit\DeleteKit;
use App\Application\ListKits\Data\KitsQuery;
use App\Application\ListKits\ListKits;
use App\Application\SaveKit\Data\KitWriting;
use App\Application\SaveKit\SaveKit;
use App\Application\SetKitPhotos\Data\KitPhotosChange;
use App\Application\SetKitPhotos\SetKitPhotos;
use App\Application\Shared\KitBagInput;
use App\Application\Shared\KitGroupInput;
use App\Application\Shared\KitInput;
use App\Application\Shared\KitLineInput;
use App\Application\Shared\KitPhotoInput;
use App\Application\ShowKit\Data\KitQuery;
use App\Application\ShowKit\ShowKit;
use App\Application\ShowKitOnSite\Data\KitToShow;
use App\Application\ShowKitOnSite\ShowKitOnSite;
use App\Application\TakeKitOffSite\Data\KitToHide;
use App\Application\TakeKitOffSite\TakeKitOffSite;
use App\Application\Views\KitBagView;
use App\Application\Views\KitGroupView;
use App\Application\Views\KitLineView;
use App\Application\Views\KitView;
use App\Domain\InvalidInput;
use App\Domain\Kit;
use App\Domain\KitFact;
use App\Domain\KitOutline;
use App\Domain\KitPhoto;
use App\Domain\KitSum;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Site;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The kits' fields of the admin subgraph (`schema/admin.graphql`), each running its use case. */
final readonly class KitResolvers
{
    public function __construct(private Pipelines $pipelines, private Shapes $shapes, private Site $site)
    {
    }

    /** @return array<string, mixed>|null */
    public function kit(string $id): ?array
    {
        $view = $this->pipelines->run(ShowKit::class, new KitQuery($id));

        return match (true) {
            $view instanceof KitView => $this->shape($view),
            $view instanceof NotFound => null,
            $view instanceof BrokenPipe => throw new RuntimeException('The kit could not be read', 0, $view->exception),
        };
    }

    /** @return list<array<string, mixed>> every kit, or those an item is in */
    public function kits(?string $itemId = null): array
    {
        $list = $this->pipelines->run(ListKits::class, new KitsQuery($itemId));
        if ($list instanceof BrokenPipe) {
            throw new RuntimeException('The kits could not be read', 0, $list->exception);
        }

        return array_map($this->shape(...), $list->kits);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function save(array $args): array
    {
        return $this->payload($this->pipelines->run(SaveKit::class, new KitWriting(
            self::input(Arguments::input($args)),
            Arguments::string($args, 'id'),
            Arguments::int($args, 'version'),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function add(array $args): array
    {
        $input = Arguments::input($args);

        return $this->payload($this->pipelines->run(AddToKit::class, new KitAddition(
            Arguments::string($input, 'kitId') ?? '',
            Arguments::string($input, 'group') ?? '',
            self::line(Arguments::input($input, 'line')),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function setPhotos(array $args): array
    {
        return $this->payload($this->pipelines->run(SetKitPhotos::class, new KitPhotosChange(
            Arguments::string($args, 'id') ?? '',
            Arguments::int($args, 'version') ?? 0,
            self::photos($args),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function showOnSite(array $args): array
    {
        $input = Arguments::input($args);

        return $this->payload($this->pipelines->run(ShowKitOnSite::class, new KitToShow(
            Arguments::string($input, 'kitId') ?? '',
            Arguments::string($input, 'slug'),
        )));
    }

    /** @return array<string, mixed> */
    public function takeOffSite(string $id): array
    {
        return $this->payload($this->pipelines->run(TakeKitOffSite::class, new KitToHide($id)));
    }

    /** @return array<string, mixed> */
    public function delete(string $id): array
    {
        $deleted = $this->pipelines->run(DeleteKit::class, new KitDeletion($id));

        return match (true) {
            $deleted instanceof Kit => ['deletedKitId' => $deleted->id, 'userErrors' => []],
            $deleted instanceof NotFound => ['deletedKitId' => null, 'userErrors' => Shapes::userErrors($deleted)],
            $deleted instanceof BrokenPipe => throw new RuntimeException(
                'The kit could not be deleted',
                0,
                $deleted->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private function payload(Kit|InvalidInput|NotFound|NotAllowed|BrokenPipe $result): array
    {
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException('The kit could not be saved', 0, $result->exception);
        }

        return $result instanceof Kit
            ? ['kit' => $this->kit($result->id), 'userErrors' => []]
            : ['kit' => null, 'userErrors' => Shapes::userErrors($result)];
    }

    /** @return array<string, mixed> */
    private function shape(KitView $view): array
    {
        $kit = $view->kit;
        $content = $kit->content;

        return [
            'id' => $kit->id,
            'version' => $kit->version,
            'name' => $content->name,
            'text' => $content->text,
            'describes' => $view->describes === null ? null : $this->shapes->item($view->describes),
            'facts' => array_map(
                static fn (KitFact $f): array => ['name' => $f->name, 'value' => $f->value],
                $content->facts,
            ),
            'variants' => $content->variants,
            'sums' => array_map(self::sum(...), $view->sums),
            'groups' => array_map(fn (KitGroupView $g): array => [
                'name' => $g->name,
                'sums' => array_map(self::sum(...), $g->sums),
                'lines' => array_map($this->lineShape(...), $g->lines),
            ], $view->groups),
            'bags' => array_map(fn (KitBagView $b): array => [
                'name' => $b->bag->name,
                'liters' => $b->bag->liters,
                'item' => $b->item === null ? null : $this->shapes->item($b->item),
                'sums' => array_map(self::sum(...), $b->sums),
            ], $view->bags),
            'photos' => array_map(static fn (KitPhoto $p): array => [
                'fileId' => $p->file->fileId,
                'path' => $p->file->path,
                'name' => $p->file->name,
                'mediaType' => $p->file->mediaType,
                'size' => $p->file->size,
                'title' => $p->title,
                'width' => $p->width,
                'height' => $p->height,
                'outlines' => array_map(
                    static fn (KitOutline $o): array => ['bag' => $o->bag, 'path' => $o->path],
                    $p->outlines,
                ),
            ], $content->photos),
            'site' => $view->site === null ? null : [
                'url' => $this->site->kitAt($view->site->slug),
                'slug' => $view->site->slug,
                'publishedAt' => Shapes::time($view->site->publishedAt),
                'isShown' => $view->site->isShown,
            ],
            'siteSlug' => $view->siteSlug,
            'privateElsewhere' => array_map($this->shapes->item(...), $view->privateElsewhere),
            'createdAt' => Shapes::time($kit->createdAt),
            'updatedAt' => Shapes::time($kit->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    private function lineShape(KitLineView $view): array
    {
        $line = $view->line;
        $facts = $view->item?->item->facts;

        return [
            'item' => $view->item === null ? null : $this->shapes->item($view->item),
            'name' => $facts === null ? ($line->name ?? '') : $facts->name->asString(),
            'brand' => $facts === null ? $line->brand : $facts->brand,
            'model' => $facts === null ? $line->model : $facts->model,
            'weight' => Shapes::weight($view->weight),
            'quantity' => $line->quantity,
            'bag' => $line->bag,
            'part' => $line->part,
            'variant' => $line->variant,
            'isWorn' => $line->isWorn,
            'isPrivate' => $line->isPrivate,
            'isTaken' => $view->isTaken,
            'note' => $line->note,
        ];
    }

    /** @return array<string, mixed> */
    private static function sum(KitSum $sum): array
    {
        return [
            'variant' => $sum->variant,
            'things' => $sum->things,
            'carriedGrams' => $sum->carriedGrams,
            'wornGrams' => $sum->wornGrams,
            'carriedNotWeighed' => $sum->carriedNotWeighed,
            'wornNotWeighed' => $sum->wornNotWeighed,
        ];
    }

    /** @param array<string, mixed> $input */
    private static function input(array $input): KitInput
    {
        return new KitInput(
            Arguments::string($input, 'name') ?? '',
            Arguments::string($input, 'text'),
            Arguments::string($input, 'describesItemId'),
            array_map(static fn (array $f): array => [
                Arguments::string($f, 'name') ?? '',
                Arguments::string($f, 'value') ?? '',
            ], Arguments::inputs($input, 'facts')),
            Arguments::strings($input, 'variants'),
            array_map(static fn (array $b): KitBagInput => new KitBagInput(
                Arguments::string($b, 'name') ?? '',
                Arguments::float($b, 'liters'),
                Arguments::string($b, 'itemId'),
            ), Arguments::inputs($input, 'bags')),
            array_map(static fn (array $g): KitGroupInput => new KitGroupInput(
                Arguments::string($g, 'name') ?? '',
                array_map(self::line(...), Arguments::inputs($g, 'lines')),
            ), Arguments::inputs($input, 'groups')),
            // left out, they stay as they are
            is_array($input['photos'] ?? null) ? self::photos($input) : null,
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return list<KitPhotoInput>
     */
    private static function photos(array $input): array
    {
        return array_map(static fn (array $p): KitPhotoInput => new KitPhotoInput(
            Arguments::string($p, 'fileId'),
            Arguments::string($p, 'path'),
            Arguments::string($p, 'name'),
            Arguments::string($p, 'mediaType'),
            Arguments::int($p, 'size'),
            Arguments::string($p, 'title'),
            Arguments::int($p, 'width') ?? 0,
            Arguments::int($p, 'height') ?? 0,
            array_map(static fn (array $o): array => [
                Arguments::string($o, 'bag') ?? '',
                Arguments::string($o, 'path') ?? '',
            ], Arguments::inputs($p, 'outlines')),
        ), Arguments::inputs($input, 'photos'));
    }

    /** @param array<string, mixed> $input */
    private static function line(array $input): KitLineInput
    {
        return new KitLineInput(
            Arguments::string($input, 'itemId'),
            Arguments::string($input, 'name'),
            Arguments::string($input, 'brand'),
            Arguments::string($input, 'model'),
            Arguments::weight($input, 'weight'),
            Arguments::int($input, 'quantity') ?? 1,
            Arguments::string($input, 'bag'),
            Arguments::string($input, 'part'),
            Arguments::string($input, 'variant'),
            Arguments::bool($input, 'isWorn') ?? false,
            Arguments::bool($input, 'isPrivate') ?? false,
            Arguments::string($input, 'note'),
        );
    }
}
