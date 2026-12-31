<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What the owner says about an item: its name, brand, model, details (one line: size, color,
 * capacity), serial number, how many, where it is, how it came (bought, a gift), the day it
 * arrived, its price (its line on the order, all of them together), its warranty and its return
 * window, what one piece weighs, and what the owner thinks of it (for others to read). Every part is
 * checked by the time it is here.
 */
final readonly class ItemFacts
{
    public const int MAX_QUANTITY = 100000;
    public const int MAX_ABOUT = 500;

    private function __construct(
        public ItemName $name,
        public ?string $brand,
        public ?string $model,
        public ?string $details,
        public ?string $serialNumber,
        public int $quantity,
        public ?string $location,
        public Acquisition $acquired,
        public ?PartialDate $acquiredOn,
        public ?Money $price,
        public ?Day $warrantyUntil,
        public ?string $warrantyNote,
        public ?Day $returnBy,
        public ?Weight $weight,
        public ?string $about,
    ) {
    }

    /** The facts, or why not: a quantity is a whole number from 1. */
    public static function from(
        ItemName $name,
        ?string $brand,
        ?string $model,
        ?string $details,
        ?string $serialNumber,
        int $quantity,
        ?string $location,
        Acquisition $acquired,
        ?PartialDate $acquiredOn,
        ?Money $price,
        ?Day $warrantyUntil,
        ?string $warrantyNote,
        ?Day $returnBy,
        ?Weight $weight,
        ?string $about,
    ): self|InvalidInput {
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            return new InvalidInput('INVALID_QUANTITY', ['input', 'quantity'], 'A quantity is a whole number from 1.');
        }

        return new self(
            $name,
            $brand,
            $model,
            $details,
            $serialNumber,
            $quantity,
            $location,
            $acquired,
            $acquiredOn,
            $price,
            $warrantyUntil,
            $warrantyNote,
            $returnBy,
            $weight,
            $about,
        );
    }

    /** The name, brand and model in one line: "Frame bag, Ortlieb Frame-Pack". */
    public function title(): string
    {
        $make = trim(($this->brand ?? '') . ' ' . ($this->model ?? ''));

        return $make === '' ? $this->name->asString() : $this->name->asString() . ', ' . $make;
    }
}
