<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\Shared\ItemInput;
use App\Application\Shared\MoneyInput;
use PHPUnit\Framework\TestCase;

/** An update's fields laid over an item's: those given win (null clears), the others stay. */
final class ItemInputTest extends TestCase
{
    public function testTheFieldsGivenWinNullClears(): void
    {
        $own = new ItemInput('Dishwasher', 'Bosch', location: 'kitchen', price: new MoneyInput('189990.00', 'HUF'));

        $laid = $own->overlaid(new ItemInput(model: 'SMS4HVI33E'), ['model', 'location']);

        self::assertEquals(
            new ItemInput('Dishwasher', 'Bosch', 'SMS4HVI33E', price: new MoneyInput('189990.00', 'HUF')),
            $laid,
        );
    }

    public function testWarrantyMonthsReplaceTheDay(): void
    {
        $own = new ItemInput('Kettle', acquiredOn: '2026-01-31', warrantyUntil: '2027-01-31');

        $laid = $own->overlaid(new ItemInput(warrantyMonths: 36), ['warrantyMonths']);

        self::assertNull($laid->warrantyUntil);
        self::assertSame(36, $laid->warrantyMonths);
        self::assertSame('2026-01-31', $laid->acquiredOn);
    }

    public function testNothingGivenNothingChanges(): void
    {
        $own = new ItemInput('Kettle', warrantyUntil: '2027-01-31');

        self::assertEquals($own, $own->overlaid(new ItemInput(name: 'Teapot'), []));
    }
}
