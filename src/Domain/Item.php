<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Something the owner has or had: its facts, its category, the purchase it came with, and its
 * status: in use, or gone (returned, sold, …) since a day, with the refund or the price of a sale;
 * which of its links is its official page, and which of its photos visitors of the owner's site see.
 * Gone is not deleted: deleting is for mistakes, restorable for 30 days, then purged.
 */
final readonly class Item
{
    public function __construct(
        public string $id,
        public ItemFacts $facts,
        public ?string $categoryId,
        public ?string $purchaseId,
        public ItemStatus $status,
        public ?Day $goneOn,
        public ?Money $goneAmount,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $deletedAt = null,
        public ?string $officialLinkId = null,
        public ?string $sitePhotoId = null,
    ) {
    }

    public static function add(
        string $id,
        ItemFacts $facts,
        ?string $categoryId,
        ?string $purchaseId,
        DateTimeImmutable $at,
    ): self {
        return new self($id, $facts, $categoryId, $purchaseId, ItemStatus::InUse, null, null, $at, $at);
    }

    /** In use and not deleted: the lists show it by default, and it gets reminders. */
    public function isInUse(): bool
    {
        return $this->status === ItemStatus::InUse && $this->deletedAt === null;
    }

    public function changed(ItemFacts $facts, ?string $categoryId, ?string $purchaseId, DateTimeImmutable $at): self
    {
        return new self(
            $this->id,
            $facts,
            $categoryId,
            $purchaseId,
            $this->status,
            $this->goneOn,
            $this->goneAmount,
            $this->createdAt,
            $at,
            $this->deletedAt,
            $this->officialLinkId,
            $this->sitePhotoId,
        );
    }

    /** Its official page is this link of its own (null: none). */
    public function withOfficialLink(?string $entryId): self
    {
        return new self(
            $this->id,
            $this->facts,
            $this->categoryId,
            $this->purchaseId,
            $this->status,
            $this->goneOn,
            $this->goneAmount,
            $this->createdAt,
            $this->updatedAt,
            $this->deletedAt,
            $entryId,
            $this->sitePhotoId,
        );
    }

    /** Visitors of the owner's site see this photo of its own (null: none). */
    public function withSitePhoto(?string $entryId, DateTimeImmutable $at): self
    {
        return new self(
            $this->id,
            $this->facts,
            $this->categoryId,
            $this->purchaseId,
            $this->status,
            $this->goneOn,
            $this->goneAmount,
            $this->createdAt,
            $at,
            $this->deletedAt,
            $this->officialLinkId,
            $entryId,
        );
    }

    /**
     * Touched: an entry was taken out, and with it the official page or the photo on the site when it was that. No
     * other takes its place: the owner chooses what visitors see.
     */
    public function withoutEntry(string $entryId, DateTimeImmutable $at): self
    {
        $touched = $this->sitePhotoId === $entryId ? $this->withSitePhoto(null, $at) : $this->touched($at);

        return $this->officialLinkId === $entryId ? $touched->withOfficialLink(null) : $touched;
    }

    /** Off its purchase (the purchase was deleted). */
    public function withoutPurchase(DateTimeImmutable $at): self
    {
        return $this->changed($this->facts, $this->categoryId, null, $at);
    }

    /** Touched: an entry was added. */
    public function touched(DateTimeImmutable $at): self
    {
        return $this->changed($this->facts, $this->categoryId, $this->purchaseId, $at);
    }

    /** Gone since a day; an amount only for a return (the refund) or a sale. */
    public function gone(
        ItemStatus $status,
        Day $on,
        ?Money $amount,
        DateTimeImmutable $at,
    ): self|NotAllowed|InvalidInput {
        if (!$status->isGone()) {
            return new InvalidInput(
                'INVALID_STATUS',
                ['input', 'status'],
                'Gone is RETURNED, SOLD, GIVEN_AWAY, THROWN_OUT, LOST or BROKEN.',
            );
        }
        if ($this->status->isGone()) {
            return new NotAllowed('ALREADY_GONE', 'The item is gone already: mark it in use first to change how.');
        }
        if ($amount !== null && !$status->hasAmount()) {
            return new InvalidInput(
                'INVALID_MONEY',
                ['input', 'amount'],
                'Only a return (the refund) or a sale has an amount.',
            );
        }

        return $this->withStatus($status, $on, $amount, $at);
    }

    /** In use again (marked gone by mistake, or got back). */
    public function inUseAgain(DateTimeImmutable $at): self|NotAllowed
    {
        return $this->status->isGone()
            ? $this->withStatus(ItemStatus::InUse, null, null, $at)
            : new NotAllowed('NOT_GONE', 'The item is in use.');
    }

    public function delete(DateTimeImmutable $at): self|NotAllowed
    {
        return $this->deletedAt !== null
            ? new NotAllowed('ALREADY_DELETED', 'The item is deleted already.')
            : $this->withDeletedAt($at);
    }

    public function restore(): self|NotAllowed
    {
        return $this->deletedAt === null
            ? new NotAllowed('NOT_DELETED', 'The item is not deleted.')
            : $this->withDeletedAt(null);
    }

    /** The day it sorts by: the day it arrived (a partial date's first day), else the day it was added. */
    public function sortDay(): string
    {
        return $this->facts->acquiredOn?->firstDay()->iso ?? $this->createdAt->format('Y-m-d');
    }

    private function withStatus(ItemStatus $status, ?Day $on, ?Money $amount, DateTimeImmutable $at): self
    {
        return new self(
            $this->id,
            $this->facts,
            $this->categoryId,
            $this->purchaseId,
            $status,
            $on,
            $amount,
            $this->createdAt,
            $at,
            $this->deletedAt,
            $this->officialLinkId,
            $this->sitePhotoId,
        );
    }

    private function withDeletedAt(?DateTimeImmutable $at): self
    {
        return new self(
            $this->id,
            $this->facts,
            $this->categoryId,
            $this->purchaseId,
            $this->status,
            $this->goneOn,
            $this->goneAmount,
            $this->createdAt,
            $this->updatedAt,
            $at,
            $this->officialLinkId,
            $this->sitePhotoId,
        );
    }
}
