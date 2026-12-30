<?php

declare(strict_types=1);

namespace App\Domain;

/** What a mail about an order reports. */
enum OrderMailKind: string
{
    case Ordered = 'ordered';
    case Shipped = 'shipped';
    case DateChanged = 'date_changed';
    case OutForDelivery = 'out_for_delivery';
    case ReadyToPickUp = 'ready_to_pick_up';
    case Delivered = 'delivered';
    case Canceled = 'canceled';
    case Invoice = 'invoice';
    case Other = 'other';

    /** What it says of a parcel; null when it says nothing of one. */
    public function parcelStatus(): ?ParcelStatus
    {
        return match ($this) {
            self::Shipped, self::DateChanged => ParcelStatus::Shipped,
            self::OutForDelivery => ParcelStatus::OutForDelivery,
            self::ReadyToPickUp => ParcelStatus::ReadyToPickUp,
            self::Delivered => ParcelStatus::Delivered,
            self::Ordered, self::Canceled, self::Invoice, self::Other => null,
        };
    }
}
