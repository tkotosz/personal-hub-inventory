<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\PublicKit;
use App\Domain\PublicKits;

use function Safe\base64_decode;
use function Safe\json_decode;

/** What visitors read, from the tables made for them: `site_kits`, `site_kit_slugs`, `site_kit_pictures`, and no other. */
final readonly class PostgresPublicKits implements PublicKits
{
    public function __construct(private Database $database)
    {
    }

    public function all(): array
    {
        return $this->read('', []);
    }

    public function at(string $slug): ?PublicKit
    {
        return $this->read('AND kit = (SELECT kit FROM site_kit_slugs WHERE slug = ?)', [$slug])[0] ?? null;
    }

    public function picture(string $name, string $size): ?string
    {
        if (!in_array($size, ['small', 'large'], true)) {
            return null;
        }
        $row = $this->database->rows(
            "SELECT encode($size, 'base64') AS bytes FROM site_kit_pictures WHERE name = ?",
            [$name],
        )[0] ?? [];
        $bytes = Database::textOrNull($row, 'bytes');

        return $bytes === null ? null : base64_decode($bytes, true);
    }

    /**
     * @param list<string> $values
     * @return list<PublicKit>
     */
    private function read(string $where, array $values): array
    {
        $kits = $this->database->rows(
            "SELECT kit, slug, content FROM site_kits WHERE content IS NOT NULL $where"
            . ' ORDER BY position COLLATE "C", slug',
            $values,
        );
        if ($kits === []) {
            return [];
        }
        $ids = array_map(static fn (array $row): string => Database::text($row, 'kit'), $kits);
        $made = [];
        foreach (
            $this->database->rows(
                'SELECT name, width, height FROM site_kit_pictures WHERE small IS NOT NULL AND kit IN ('
                . Database::marks($ids, 'uuid') . ')',
                $ids,
            ) as $row
        ) {
            $made[Database::text($row, 'name')] = [
                'width' => Database::int($row, 'width'),
                'height' => Database::int($row, 'height'),
            ];
        }

        return array_map(static function (array $row) use ($made): PublicKit {
            $content = json_decode(Database::text($row, 'content'), true);

            return PublicKit::of(Database::text($row, 'slug'), is_array($content) ? $content : [], $made);
        }, $kits);
    }
}
