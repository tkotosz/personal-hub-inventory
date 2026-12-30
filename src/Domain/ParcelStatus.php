<?php

declare(strict_types=1);

namespace App\Domain;

/** Where a parcel is, as the shop's or the courier's latest mail says. */
enum ParcelStatus: string
{
    case Shipped = 'SHIPPED';
    case OutForDelivery = 'OUT_FOR_DELIVERY';
    case ReadyToPickUp = 'READY_TO_PICK_UP';
    case Delivered = 'DELIVERED';
}
