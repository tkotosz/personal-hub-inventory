<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Where an order is: on its way (ordered, shipped, out for delivery, ready to pick up), arrived and
 * waiting to be put away, or closed (put away, canceled, never came).
 */
enum OrderStatus: string
{
    case Ordered = 'ORDERED';
    case Shipped = 'SHIPPED';
    case OutForDelivery = 'OUT_FOR_DELIVERY';
    case ReadyToPickUp = 'READY_TO_PICK_UP';
    case Arrived = 'ARRIVED';
    case PutAway = 'PUT_AWAY';
    case Canceled = 'CANCELED';
    case NeverCame = 'NEVER_CAME';

    public function isClosed(): bool
    {
        return match ($this) {
            self::PutAway, self::Canceled, self::NeverCame => true,
            default => false,
        };
    }
}
