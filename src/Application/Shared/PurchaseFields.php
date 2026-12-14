<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Currency;
use App\Domain\InvalidInput;
use App\Domain\Line;
use App\Domain\Purchase;
use App\Domain\PurchaseFacts;
use App\Domain\WebAddress;

/** A purchase's fields as given, read into its facts; and back, for an update. */
final readonly class PurchaseFields
{
    public static function read(PurchaseInput $input, Currency $currency): PurchaseFacts|InvalidInput
    {
        $shop = Line::optional($input->shop, 'shop');
        if ($shop === null) {
            return new InvalidInput('INVALID_SHOP', ['input', 'shop'], 'Where it was ordered is needed.');
        }
        if ($shop instanceof InvalidInput) {
            return $shop;
        }
        $seller = Line::optional($input->seller, 'seller');
        if ($seller instanceof InvalidInput) {
            return $seller;
        }
        $orderNumber = Line::optional($input->orderNumber, 'orderNumber', 100);
        if ($orderNumber instanceof InvalidInput) {
            return $orderNumber;
        }
        $orderedOn = ItemFields::day($input->orderedOn, 'orderedOn');
        if ($orderedOn === null) {
            return new InvalidInput(
                'INVALID_DATE',
                ['input', 'orderedOn'],
                'The day it was ordered is needed (YYYY-MM-DD).',
            );
        }
        if ($orderedOn instanceof InvalidInput) {
            return $orderedOn;
        }
        $total = ItemFields::money($input->total, $currency, ['input', 'total', 'amount']);
        if ($total instanceof InvalidInput) {
            return $total;
        }
        $link = null;
        if ($input->orderLink !== null && trim($input->orderLink) !== '') {
            $link = WebAddress::from($input->orderLink, ['input', 'orderLink'], 'INVALID_LINK');
            if ($link instanceof InvalidInput) {
                return $link;
            }
        }

        return new PurchaseFacts($shop, $seller, $orderNumber, $orderedOn, $total, $link);
    }

    public static function of(Purchase $purchase): PurchaseInput
    {
        $facts = $purchase->facts;

        return new PurchaseInput(
            $facts->shop,
            $facts->seller,
            $facts->orderNumber,
            $facts->orderedOn->iso,
            $facts->total === null ? null : new MoneyInput($facts->total->decimal(), $facts->total->currency->code),
            $facts->orderLink,
        );
    }
}
