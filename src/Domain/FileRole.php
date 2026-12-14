<?php

declare(strict_types=1);

namespace App\Domain;

/** What a file is to an item or a purchase, so a page or Claude can find "the receipt". */
enum FileRole: string
{
    case Receipt = 'RECEIPT';
    case Warranty = 'WARRANTY';
    case Manual = 'MANUAL';
    case Photo = 'PHOTO';
    case Other = 'OTHER';
}
