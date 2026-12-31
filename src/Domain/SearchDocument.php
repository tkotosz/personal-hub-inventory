<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeZone;

/**
 * An item as personal-hub's search service keeps it (contract/search.md): type `item`, its name,
 * brand and model as the title; its details, what the owner thinks of it, serial number, purchase (shop, seller, order
 * number), category, location and the words of its entries as the text; a link to its page, the
 * day it arrived, and its category and status as keywords. Its
 * words describe the thing, so search finds it by meaning too.
 */
final readonly class SearchDocument
{
    public const int MAX_TEXT = 20000;

    /** @param list<string> $keywords */
    private function __construct(
        public string $id,
        public string $title,
        public string $text,
        public string $link,
        public ?string $date,
        public array $keywords,
    ) {
    }

    /** @param list<Entry> $entries */
    public static function of(
        Item $item,
        ?Category $category,
        ?Purchase $purchase,
        array $entries,
        DateTimeZone $zone,
    ): self {
        $facts = $item->facts;
        $words = array_filter([
            $facts->details,
            $facts->about,
            $facts->serialNumber,
            $purchase?->facts->shop,
            $purchase?->facts->seller,
            $purchase?->facts->orderNumber,
            $category?->name->asString(),
            $facts->location,
            $facts->warrantyNote,
            ...array_map(static fn (Entry $entry): string => $entry->words(), $entries),
        ], static fn (?string $w): bool => $w !== null && $w !== '');
        $date = $facts->acquiredOn?->firstDay()->at(null, $zone);

        return new self(
            $item->id,
            $facts->title(),
            mb_substr(implode("\n", $words), 0, self::MAX_TEXT),
            "/inventory/$item->id",
            $date?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
            array_values(array_filter([
                $category?->name->asString(),
                $item->status->words(),
                $item->status->isGone() ? 'gone' : null,
            ], static fn (?string $w): bool => $w !== null)),
        );
    }

    /** All its words in one text, for the service's own search (title first). */
    public function allWords(): string
    {
        return $this->title . "\n" . $this->text;
    }

    /** @return array<string, mixed> the `inventory.searchDocument.updated` event's data */
    public function data(): array
    {
        return array_filter([
            'type' => 'item',
            'id' => $this->id,
            'title' => mb_substr($this->title, 0, 300),
            'text' => $this->text === '' ? null : $this->text,
            'link' => $this->link,
            'date' => $this->date,
            'keywords' => $this->keywords,
            'described' => true,
        ], static fn (mixed $v): bool => $v !== null);
    }
}
