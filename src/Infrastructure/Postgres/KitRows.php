<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\FileRef;
use App\Domain\Kit;
use App\Domain\KitBag;
use App\Domain\KitContent;
use App\Domain\KitFact;
use App\Domain\KitGroup;
use App\Domain\KitLine;
use App\Domain\KitOutline;
use App\Domain\KitPhoto;
use App\Domain\Weight;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;

/** Kits to the table's rows and back: what a kit holds is one JSON document. A row that holds no kit throws. */
final readonly class KitRows
{
    public const string COLUMNS = 'id, version, content, '
        . "to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS created_at, "
        . "to_char(updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS updated_at";

    public static function content(KitContent $content): string
    {
        return json_encode([
            'text' => $content->text,
            'describes' => $content->describesId,
            'facts' => array_map(static fn (KitFact $f): array => [$f->name, $f->value], $content->facts),
            'variants' => $content->variants,
            'bags' => array_map(static fn (KitBag $b): array => [
                'name' => $b->name,
                'liters' => $b->liters,
                'item' => $b->itemId,
            ], $content->bags),
            'groups' => array_map(static fn (KitGroup $g): array => [
                'name' => $g->name,
                'lines' => array_map(self::lineData(...), $g->lines),
            ], $content->groups),
            'photos' => array_map(static fn (KitPhoto $p): array => [
                'file' => $p->file->fileId,
                'path' => $p->file->path,
                'name' => $p->file->name,
                'mediaType' => $p->file->mediaType,
                'size' => $p->file->size,
                'title' => $p->title,
                'width' => $p->width,
                'height' => $p->height,
                'outlines' => array_map(static fn (KitOutline $o): array => [$o->bag, $o->path], $p->outlines),
            ], $content->photos),
        ], JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @param array<array-key, mixed> $row with the kit's name beside its COLUMNS
     * @throws RuntimeException a row that is no kit
     */
    public static function kit(array $row): Kit
    {
        $data = json_decode(self::text($row, 'content') ?? '', true);
        $data = is_array($data) ? $data : [];
        $content = KitContent::from(
            self::needed(self::text($row, 'name')),
            self::text($data, 'text'),
            self::text($data, 'describes'),
            array_map(static fn (array $f): KitFact => new KitFact(
                self::needed(self::text($f, 0)),
                self::needed(self::text($f, 1)),
            ), self::list($data, 'facts')),
            array_values(array_filter(is_array($data['variants'] ?? null) ? $data['variants'] : [], is_string(...))),
            array_map(static fn (array $b): KitBag => new KitBag(
                self::needed(self::text($b, 'name')),
                is_float($b['liters'] ?? null) || is_int($b['liters'] ?? null) ? (float) $b['liters'] : null,
                self::text($b, 'item'),
            ), self::list($data, 'bags')),
            array_map(static fn (array $g): KitGroup => new KitGroup(
                self::needed(self::text($g, 'name')),
                array_map(self::line(...), self::list($g, 'lines')),
            ), self::list($data, 'groups')),
            array_map(self::photo(...), self::list($data, 'photos')),
        );

        return new Kit(
            self::needed(self::text($row, 'id')),
            is_int($row['version'] ?? null) ? $row['version'] : self::noKit(),
            $content instanceof KitContent ? $content : self::noKit(),
            InventoryRows::moment($row, 'created_at') ?? self::noKit(),
            InventoryRows::moment($row, 'updated_at') ?? self::noKit(),
        );
    }

    /** @return array<string, mixed> what the line has; what it has not is left out */
    private static function lineData(KitLine $line): array
    {
        return array_filter([
            'item' => $line->itemId,
            'name' => $line->name,
            'brand' => $line->brand,
            'model' => $line->model,
            'grams' => $line->weight?->grams,
            'from' => $line->weight?->from->value,
            'quantity' => $line->quantity,
            'bag' => $line->bag,
            'part' => $line->part,
            'variant' => $line->variant,
            'worn' => $line->isWorn ?: null,
            'private' => $line->isPrivate ?: null,
            'note' => $line->note,
        ], static fn (mixed $v): bool => $v !== null);
    }

    /**
     * @param array<array-key, mixed> $data
     * @throws RuntimeException a line that is none
     */
    private static function line(array $data): KitLine
    {
        $weight = is_int($data['grams'] ?? null)
            ? Weight::from($data['grams'], self::text($data, 'from') ?? '', [])
            : null;

        return new KitLine(
            self::text($data, 'item'),
            self::text($data, 'name'),
            self::text($data, 'brand'),
            self::text($data, 'model'),
            $weight === null || $weight instanceof Weight
                ? $weight
                : throw new RuntimeException('A stored weight is not a weight'),
            is_int($data['quantity'] ?? null) ? $data['quantity'] : 1,
            self::text($data, 'bag'),
            self::text($data, 'part'),
            self::text($data, 'variant'),
            ($data['worn'] ?? null) === true,
            ($data['private'] ?? null) === true,
            self::text($data, 'note'),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     * @throws RuntimeException a photo that is none
     */
    private static function photo(array $data): KitPhoto
    {
        $number = static fn (string $key): ?int => is_int($data[$key] ?? null) ? $data[$key] : null;
        $photo = KitPhoto::from(
            FileRef::restore(
                self::needed(self::text($data, 'file')),
                self::needed(self::text($data, 'path')),
                self::needed(self::text($data, 'name')),
                self::text($data, 'mediaType'),
                $number('size'),
            ),
            self::text($data, 'title'),
            $number('width') ?? 0,
            $number('height') ?? 0,
            array_map(static function (array $o): KitOutline {
                $outline = KitOutline::from(self::needed(self::text($o, 0)), self::needed(self::text($o, 1)), []);

                return $outline instanceof KitOutline ? $outline : self::noKit();
            }, self::list($data, 'outlines')),
            [],
        );

        return $photo instanceof KitPhoto ? $photo : self::noKit();
    }

    /** @param array<array-key, mixed> $data */
    private static function text(array $data, string|int $key): ?string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : null;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<array<array-key, mixed>>
     */
    private static function list(array $data, string $key): array
    {
        return array_values(array_filter(is_array($data[$key] ?? null) ? $data[$key] : [], is_array(...)));
    }

    private static function needed(?string $text): string
    {
        return $text ?? self::noKit();
    }

    private static function noKit(): never
    {
        throw new RuntimeException('A stored kit is not a kit');
    }
}
