<?php

declare(strict_types=1);

namespace App\Application\Shared;

/**
 * An item's fields as given (`ItemFields` reads them). `category`: a category's name, matched
 * ignoring case and accents, or a new one. `acquiredOn`: `YYYY`, `YYYY-MM` or `YYYY-MM-DD`.
 * `warrantyMonths`: the warranty counted from `acquiredOn`, instead of `warrantyUntil`.
 */
final readonly class ItemInput
{
    public function __construct(
        public ?string $name = null,
        public ?string $brand = null,
        public ?string $model = null,
        public ?string $details = null,
        public ?string $serialNumber = null,
        public ?int $quantity = null,
        public ?string $category = null,
        public ?string $location = null,
        public ?string $acquired = null,
        public ?string $acquiredOn = null,
        public ?MoneyInput $price = null,
        public ?string $warrantyUntil = null,
        public ?int $warrantyMonths = null,
        public ?string $warrantyNote = null,
        public ?string $returnBy = null,
        public ?WeightInput $weight = null,
        public ?string $about = null,
    ) {
    }

    /**
     * These fields with the ones named in `$given` taken from the change (a field given as null
     * is cleared), for an update.
     *
     * @param list<string> $given
     */
    public function overlaid(self $change, array $given): self
    {
        $pick = static fn (string $field, mixed $mine, mixed $theirs): mixed
            => in_array($field, $given, true) ? $theirs : $mine;
        $warrantyGiven = in_array('warrantyUntil', $given, true) || in_array('warrantyMonths', $given, true);

        return new self(
            self::text($pick('name', $this->name, $change->name)),
            self::text($pick('brand', $this->brand, $change->brand)),
            self::text($pick('model', $this->model, $change->model)),
            self::text($pick('details', $this->details, $change->details)),
            self::text($pick('serialNumber', $this->serialNumber, $change->serialNumber)),
            self::number($pick('quantity', $this->quantity, $change->quantity)),
            self::text($pick('category', $this->category, $change->category)),
            self::text($pick('location', $this->location, $change->location)),
            self::text($pick('acquired', $this->acquired, $change->acquired)),
            self::text($pick('acquiredOn', $this->acquiredOn, $change->acquiredOn)),
            in_array('price', $given, true) ? $change->price : $this->price,
            $warrantyGiven ? $change->warrantyUntil : $this->warrantyUntil,
            $warrantyGiven ? $change->warrantyMonths : null,
            self::text($pick('warrantyNote', $this->warrantyNote, $change->warrantyNote)),
            self::text($pick('returnBy', $this->returnBy, $change->returnBy)),
            in_array('weight', $given, true) ? $change->weight : $this->weight,
            self::text($pick('about', $this->about, $change->about)),
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function number(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }
}
