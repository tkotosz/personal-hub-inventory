<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A kit as personal-hub's search service keeps it (contract/search.md): type `kit`, its name as the
 * title; its words, facts, groups and the things in it that are no items as the text. The items have
 * documents of their own, so theirs are not repeated here.
 */
final readonly class KitDocument
{
    /** @return array<string, mixed> the `inventory.searchDocument.updated` event's data */
    public static function of(Kit $kit): array
    {
        $content = $kit->content;
        $text = implode("\n", array_filter([
            $content->text,
            ...array_map(static fn (KitFact $f): string => "$f->name: $f->value", $content->facts),
            ...$content->variants,
            ...array_map(static fn (KitGroup $g): string => $g->name, $content->groups),
            ...array_map(static fn (KitLine $l): ?string => $l->name, $content->lines()),
        ], static fn (?string $w): bool => $w !== null));

        return array_filter([
            'type' => 'kit',
            'id' => $kit->id,
            'title' => $content->name,
            'text' => $text === '' ? null : mb_substr($text, 0, SearchDocument::MAX_TEXT),
            'link' => "/inventory/kits/$kit->id",
            'keywords' => ['kit', 'packing list'],
            'described' => true,
        ], static fn (mixed $v): bool => $v !== null);
    }
}
