<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\KitSlug;
use App\Domain\MadePicture;
use App\Domain\SiteKits;
use App\Domain\SitePage;
use App\Domain\SitePictures;
use App\Domain\WaitingPicture;
use DateTimeImmutable;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/** The owner's site in the service's PostgreSQL database (`migrations/007-site.sql`), from the owner's side. */
final readonly class PostgresSiteKits implements SiteKits, SitePictures
{
    public function __construct(
        private Database $database,
        private SiteCopies $copies,
        private EventRecorder $events,
    ) {
    }

    public function pages(): array
    {
        $pages = [];
        foreach (
            $this->database->rows(
                'SELECT kit, slug, CASE WHEN content IS NULL THEN 0 ELSE 1 END AS shown,'
                . " to_char(published_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS published_at"
                . ' FROM site_kits WHERE published_at IS NOT NULL',
            ) as $row
        ) {
            $pages[Database::text($row, 'kit')] = new SitePage(
                Database::text($row, 'slug'),
                InventoryRows::moment($row, 'published_at') ?? throw new RuntimeException('A page has no time'),
                Database::int($row, 'shown') === 1,
            );
        }

        return $pages;
    }

    public function slugOf(string $kitId): ?string
    {
        $row = $this->database->rows('SELECT slug FROM site_kits WHERE kit = ?', [$kitId])[0] ?? null;

        return $row === null ? null : Database::text($row, 'slug');
    }

    public function isFree(KitSlug $slug, string $kitId): bool
    {
        return $this->database->rows(
            'SELECT 1 FROM site_kit_slugs WHERE slug = ? AND kit IS DISTINCT FROM CAST(? AS uuid)',
            [$slug->asString(), $kitId],
        ) === [];
    }

    public function putOn(string $kitId, KitSlug $slug, DateTimeImmutable $at): bool
    {
        return $this->database->together(function () use ($kitId, $slug, $at): bool {
            $this->copies->hold();
            if (!$this->isFree($slug, $kitId)) {
                return false;
            }
            $this->database->change(
                'INSERT INTO site_kits (kit, slug, published_at, picture_key) VALUES (?, ?, ?, ?)'
                . ' ON CONFLICT (kit) DO UPDATE SET slug = EXCLUDED.slug,'
                . ' published_at = COALESCE(site_kits.published_at, EXCLUDED.published_at),'
                . ' picture_key = COALESCE(site_kits.picture_key, EXCLUDED.picture_key)',
                [$kitId, $slug->asString(), InventoryRows::time($at), bin2hex(random_bytes(16))],
            );
            $this->database->change(
                'INSERT INTO site_kit_slugs (slug, kit) VALUES (?, ?) ON CONFLICT DO NOTHING',
                [$slug->asString(), $kitId],
            );
            $this->copies->renew();
            $this->events->record('inventory.kit.updated', $kitId, ['id' => $kitId]);

            return true;
        });
    }

    public function takeOff(string $kitId): void
    {
        $this->database->together(function () use ($kitId): void {
            $this->copies->hold();
            $this->database->change('DELETE FROM site_kit_pictures WHERE kit = ?', [$kitId]);
            $this->database->change(
                'UPDATE site_kits SET published_at = NULL, picture_key = NULL, content = NULL, position = NULL'
                . ' WHERE kit = ?',
                [$kitId],
            );
            $this->copies->renew();
            $this->events->record('inventory.kit.updated', $kitId, ['id' => $kitId]);
        });
    }

    public function renew(): void
    {
        $this->database->together(function (): void {
            $this->copies->hold();
            $this->copies->renew();
        });
    }

    public function waiting(int $most, DateTimeImmutable $now): array
    {
        return array_map(
            static fn (array $row): WaitingPicture
                => new WaitingPicture(Database::text($row, 'name'), Database::text($row, 'file_id')),
            $this->database->rows(
                'SELECT name, file_id FROM site_kit_pictures WHERE small IS NULL'
                . " AND (tried_at IS NULL OR tried_at <= CAST(? AS timestamptz) - INTERVAL '1 day')"
                . ' ORDER BY name LIMIT ?',
                [InventoryRows::time($now), $most],
            ),
        );
    }

    public function keep(string $name, MadePicture $picture): void
    {
        $this->database->change(
            "UPDATE site_kit_pictures SET small = decode(?, 'base64'), large = decode(?, 'base64'), width = ?,"
            . ' height = ?, tried_at = NULL WHERE name = ?',
            [
                base64_encode($picture->small),
                base64_encode($picture->large),
                $picture->width,
                $picture->height,
                $name,
            ],
        );
    }

    public function giveUp(string $name, DateTimeImmutable $now): void
    {
        $this->database->change(
            'UPDATE site_kit_pictures SET tried_at = ? WHERE name = ?',
            [InventoryRows::time($now), $name],
        );
    }

    public function forget(string $fileId): void
    {
        $this->database->change(
            'UPDATE site_kit_pictures SET small = NULL, large = NULL, width = NULL, height = NULL, tried_at = NULL'
            . ' WHERE file_id = ?',
            [$fileId],
        );
    }
}
