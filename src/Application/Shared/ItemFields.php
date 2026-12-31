<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Acquisition;
use App\Domain\CategoryName;
use App\Domain\Currency;
use App\Domain\Day;
use App\Domain\InvalidInput;
use App\Domain\Item;
use App\Domain\ItemFacts;
use App\Domain\ItemName;
use App\Domain\Line;
use App\Domain\Money;
use App\Domain\PartialDate;
use App\Domain\Text;
use App\Domain\Weight;

/** An item's fields as given, read into its facts and its category's name; and back, for an update. */
final readonly class ItemFields
{
    /**
     * @param Day|null $orderedOn the purchase's day: `acquiredOn` when none is given
     * @return array{ItemFacts, CategoryName|null}|InvalidInput
     */
    public static function read(ItemInput $input, Currency $currency, ?Day $orderedOn): array|InvalidInput
    {
        $name = ItemName::from($input->name ?? '');
        if ($name instanceof InvalidInput) {
            return $name;
        }
        $brand = Line::optional($input->brand, 'brand', 100);
        if ($brand instanceof InvalidInput) {
            return $brand;
        }
        $model = Line::optional($input->model, 'model', 100);
        if ($model instanceof InvalidInput) {
            return $model;
        }
        $details = Line::optional($input->details, 'details');
        if ($details instanceof InvalidInput) {
            return $details;
        }
        $serialNumber = Line::optional($input->serialNumber, 'serialNumber', 100);
        if ($serialNumber instanceof InvalidInput) {
            return $serialNumber;
        }
        $location = Line::optional($input->location, 'location', 100);
        if ($location instanceof InvalidInput) {
            return $location;
        }
        $warrantyNote = Line::optional($input->warrantyNote, 'warrantyNote', 300);
        if ($warrantyNote instanceof InvalidInput) {
            return $warrantyNote;
        }
        $acquired = Acquisition::tryFrom($input->acquired ?? 'BOUGHT');
        if ($acquired === null) {
            return new InvalidInput('INVALID_ACQUIRED', ['input', 'acquired'], 'It was BOUGHT, a GIFT or OTHER.');
        }
        $acquiredOn = $orderedOn === null ? null : PartialDate::ofDay($orderedOn);
        if ($input->acquiredOn !== null && trim($input->acquiredOn) !== '') {
            $acquiredOn = PartialDate::from(trim($input->acquiredOn));
            if ($acquiredOn === null) {
                return new InvalidInput(
                    'INVALID_DATE',
                    ['input', 'acquiredOn'],
                    'The day it arrived is YYYY-MM-DD, or only YYYY-MM or YYYY.',
                );
            }
        }
        $price = self::money($input->price, $currency, ['input', 'price', 'amount']);
        if ($price instanceof InvalidInput) {
            return $price;
        }
        $warranty = self::warranty($input, $acquiredOn);
        if ($warranty instanceof InvalidInput) {
            return $warranty;
        }
        $returnBy = self::day($input->returnBy, 'returnBy');
        if ($returnBy instanceof InvalidInput) {
            return $returnBy;
        }
        $weight = self::weight($input->weight, ['input', 'weight']);
        if ($weight instanceof InvalidInput) {
            return $weight;
        }
        $about = Text::optional($input->about, ['input', 'about'], ItemFacts::MAX_ABOUT);
        if ($about instanceof InvalidInput) {
            return $about;
        }
        $category = null;
        if ($input->category !== null && trim($input->category) !== '') {
            $category = CategoryName::from($input->category, ['input', 'category']);
            if ($category instanceof InvalidInput) {
                return $category;
            }
        }
        $facts = ItemFacts::from(
            $name,
            $brand,
            $model,
            $details,
            $serialNumber,
            $input->quantity ?? 1,
            $location,
            $acquired,
            $acquiredOn,
            $price,
            $warranty,
            $warrantyNote,
            $returnBy,
            $weight,
            $about,
        );

        return $facts instanceof InvalidInput ? $facts : [$facts, $category];
    }

    /** An item's fields as they are, for an update to change some of them. */
    public static function of(Item $item, ?string $categoryName): ItemInput
    {
        $facts = $item->facts;

        return new ItemInput(
            $facts->name->asString(),
            $facts->brand,
            $facts->model,
            $facts->details,
            $facts->serialNumber,
            $facts->quantity,
            $categoryName,
            $facts->location,
            $facts->acquired->value,
            $facts->acquiredOn?->asString(),
            $facts->price === null ? null : new MoneyInput($facts->price->decimal(), $facts->price->currency->code),
            $facts->warrantyUntil?->iso,
            null,
            $facts->warrantyNote,
            $facts->returnBy?->iso,
            $facts->weight === null ? null : new WeightInput($facts->weight->grams, $facts->weight->from->value),
            $facts->about,
        );
    }

    /**
     * A weight as given; null when none was.
     *
     * @param list<string> $path the weight's field
     */
    public static function weight(?WeightInput $input, array $path): Weight|InvalidInput|null
    {
        return $input === null ? null : Weight::from($input->grams, $input->from, $path);
    }

    /**
     * An amount as given, in its currency or the owner's; null when none was given.
     *
     * @param list<string> $path the amount's field
     */
    public static function money(?MoneyInput $input, Currency $default, array $path): Money|InvalidInput|null
    {
        if ($input === null) {
            return null;
        }
        $currency = $default;
        if ($input->currency !== null && trim($input->currency) !== '') {
            $currency = Currency::from($input->currency);
            if ($currency instanceof InvalidInput) {
                $field = [...array_slice($path, 0, -1), 'currency'];

                return new InvalidInput($currency->code, $field, $currency->message);
            }
        }

        return Money::from($input->amount, $currency, $path);
    }

    /** A day as given (`YYYY-MM-DD`), or null when none was given. */
    public static function day(?string $text, string $field): Day|InvalidInput|null
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        return Day::from(trim($text)) ?? new InvalidInput('INVALID_DATE', ['input', $field], 'A day is YYYY-MM-DD.');
    }

    private static function warranty(ItemInput $input, ?PartialDate $acquiredOn): Day|InvalidInput|null
    {
        if ($input->warrantyMonths === null) {
            return self::day($input->warrantyUntil, 'warrantyUntil');
        }
        if ($input->warrantyMonths < 1 || $input->warrantyMonths > 1200) {
            return new InvalidInput(
                'INVALID_WARRANTY',
                ['input', 'warrantyMonths'],
                'Months are a whole number from 1.',
            );
        }
        $from = $acquiredOn?->day();
        if ($from === null) {
            return new InvalidInput(
                'INVALID_WARRANTY',
                ['input', 'warrantyMonths'],
                'Months of warranty count from the day it arrived: give acquiredOn as YYYY-MM-DD, or warrantyUntil.',
            );
        }

        return $from->plusMonths($input->warrantyMonths);
    }
}
