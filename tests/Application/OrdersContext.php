<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddOrder\AddOrder;
use App\Application\AddOrder\Data\NewLine;
use App\Application\AddOrder\Data\NewOrder;
use App\Application\CloseOrder\CloseOrder;
use App\Application\CloseOrder\Data\Closing;
use App\Application\ListClosedOrders\Data\ClosedQuery;
use App\Application\ListClosedOrders\ListClosedOrders;
use App\Application\MarkOrderArrived\Data\Arrival;
use App\Application\MarkOrderArrived\MarkOrderArrived;
use App\Application\PutAwayOrder\Data\KeptItem;
use App\Application\PutAwayOrder\Data\PuttingAway;
use App\Application\PutAwayOrder\PutAwayOrder;
use App\Application\ReopenOrder\Data\Reopening;
use App\Application\ReopenOrder\ReopenOrder;
use App\Application\UpdateOrder\Data\OrderChange;
use App\Application\UpdateOrder\UpdateOrder;
use App\Application\UpdatePurchase\Data\PurchaseChange;
use App\Application\UpdatePurchase\UpdatePurchase;
use App\Application\Views\OrderPage;
use App\Application\Views\OrderView;
use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\Parcel;
use App\Domain\Purchase;
use App\Infrastructure\InMemory\InMemoryInventory;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about the orders: added, corrected, arrived, put away, closed, and what the lists show. */
final class OrdersContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
        private readonly LastOrder $order,
        private readonly LastResult $last,
    ) {
    }

    #[When('the owner adds an order from :shop on :day with:')]
    public function add(string $shop, string $day, TableNode $fields): void
    {
        $this->adds(['shop' => $shop, 'orderedOn' => $day, ...InventoryContext::fields($fields)]);
    }

    #[Given('the owner added an order from :shop on :day')]
    public function added(string $shop, string $day): void
    {
        $this->adds(['shop' => $shop, 'orderedOn' => $day]);
        Assert::isInstanceOf($this->last->value, Order::class);
    }

    #[Given('the owner added an order from :shop on :day expected on :expected')]
    public function addedExpected(string $shop, string $day, string $expected): void
    {
        $this->adds(['shop' => $shop, 'orderedOn' => $day, 'expectedOn' => $expected]);
        Assert::isInstanceOf($this->last->value, Order::class);
    }

    #[Given('the owner added an order from :shop on :day of :products')]
    public function addedOf(string $shop, string $day, string $products): void
    {
        $this->adds(['shop' => $shop, 'orderedOn' => $day, 'products' => $products]);
        Assert::isInstanceOf($this->last->value, Order::class);
    }

    #[When('the owner corrects the order with:')]
    public function correct(TableNode $fields): void
    {
        $given = InventoryContext::fields($fields);
        $this->last->value = $this->pipelines->run(UpdateOrder::class, new OrderChange(
            $this->order->current(),
            Rows::purchase($given),
            $given['expectedOn'] ?? null,
            array_keys($given),
        ));
    }

    #[Given('the order from :shop arrived')]
    public function arrived(string $shop): void
    {
        $this->arrives($shop, null);
    }

    #[Given('the order from :shop arrived on :day')]
    public function arrivedOn(string $shop, string $day): void
    {
        $this->arrives($shop, $day);
    }

    #[When('the owner puts away:')]
    #[Given('the owner put away:')]
    public function putAway(TableNode $items): void
    {
        $this->putsAway($items->getColumnsHash(), false);
    }

    #[When('the owner puts away, with the rest still to come:')]
    #[Given('the owner put away, with the rest still to come:')]
    public function putAwayPart(TableNode $items): void
    {
        $this->putsAway($items->getColumnsHash(), true);
    }

    #[When('the owner puts nothing away')]
    public function putNothingAway(): void
    {
        $this->putsAway([], false);
    }

    #[When('the owner closes the order as :as')]
    public function close(string $as): void
    {
        $this->last->value = $this->pipelines->run(CloseOrder::class, new Closing($this->order->current(), $as));
    }

    #[Given('the owner closed the order :number as :as')]
    public function closed(string $number, string $as): void
    {
        $this->order->id = $this->order->numbered($number)->order->id;
        $this->close($as);
        Assert::isInstanceOf($this->last->value, Order::class);
    }

    #[When('the owner opens the order again')]
    public function reopen(): void
    {
        $this->last->value = $this->pipelines->run(ReopenOrder::class, new Reopening($this->order->current()));
    }

    #[Given('its order number is :number')]
    public function purchaseNumber(string $number): void
    {
        $changed = $this->pipelines->run(UpdatePurchase::class, new PurchaseChange(
            $this->last->purchaseId ?? '',
            Rows::purchase(['orderNumber' => $number]),
            ['orderNumber'],
        ));
        Assert::isInstanceOf($changed, Purchase::class);
    }

    #[Then('the open orders are :shops')]
    public function open(string $shops): void
    {
        Assert::same(self::shops($this->order->open()), $shops);
    }

    #[Then('the late orders are :shops')]
    public function late(string $shops): void
    {
        $late = array_values(array_filter($this->order->open(), static fn (OrderView $v): bool => $v->isLate));
        Assert::same(self::shops($late), $shops);
    }

    #[Then('no order is open')]
    public function noneOpen(): void
    {
        $this->open('');
    }

    #[Then('there are :count open orders')]
    public function openCount(int $count): void
    {
        Assert::count($this->order->open(), $count);
    }

    #[Then('the closed orders are :orders')]
    public function closedOrders(string $orders): void
    {
        $page = $this->pipelines->run(ListClosedOrders::class, new ClosedQuery(20, 0));
        Assert::isInstanceOf($page, OrderPage::class);
        Assert::same(implode(', ', array_map(
            static fn (OrderView $v): string => "{$v->order->shop} {$v->order->status()->value}",
            $page->orders,
        )), $orders);
    }

    #[Then('the order from :shop is :status')]
    public function status(string $shop, string $status): void
    {
        Assert::same($this->order->from($shop)->order->status()->value, $status);
    }

    #[Then('the order from :shop has the number :number')]
    public function number(string $shop, string $number): void
    {
        Assert::same($this->order->from($shop)->order->orderNumber, $number);
    }

    #[Then('the order from :shop is due on :day')]
    public function due(string $shop, string $day): void
    {
        Assert::same($this->order->from($shop)->order->dueOn()?->iso, $day);
    }

    #[Then('the order from :shop has the products :names')]
    public function products(string $shop, string $names): void
    {
        Assert::same(self::names($this->order->from($shop)->order->lines), $names);
    }

    #[Then('the order from :shop keeps :names')]
    public function keeps(string $shop, string $names): void
    {
        $keeps = static fn (OrderLine $l): bool => $l->keeps;
        $lines = array_values(array_filter($this->order->from($shop)->order->lines, $keeps));
        Assert::same(self::names($lines), $names);
    }

    #[Then('the order from :shop has :count mails')]
    public function mails(string $shop, int $count): void
    {
        Assert::count($this->order->from($shop)->order->mails, $count);
    }

    #[Then('the order from :shop has the parcels :numbers')]
    public function parcels(string $shop, string $numbers): void
    {
        Assert::same(self::numbers($this->order->from($shop)), $numbers);
    }

    #[Then('the order :number has the parcels :numbers')]
    public function parcelsOf(string $number, string $numbers): void
    {
        Assert::same(self::numbers($this->order->numbered($number)), $numbers);
    }

    #[Then('the order from :shop came on :day')]
    public function cameOn(string $shop, string $day): void
    {
        Assert::same($this->order->from($shop)->order->arrivedOn()?->iso, $day);
    }

    #[Then('the order from :shop needs a look')]
    public function needsLook(string $shop): void
    {
        Assert::true($this->order->from($shop)->order->needsLook);
    }

    #[Then('no order is a stray')]
    public function noStray(): void
    {
        Assert::same(array_filter($this->order->open(), static fn (OrderView $v): bool => $v->order->isStray()), []);
    }

    #[Then('the stray from :shop may belong to :count orders')]
    public function mayBelong(string $shop, int $count): void
    {
        $stray = $this->order->stray();
        Assert::same($stray->order->shop, $shop);
        Assert::count($stray->mayBelongTo, $count);
    }

    /** @param array<string, string> $row */
    private function adds(array $row): void
    {
        $this->last->value = $this->pipelines->run(AddOrder::class, new NewOrder(
            Rows::purchase($row),
            ($row['expectedOn'] ?? '') ?: null,
            array_map(static fn (array $p): NewLine => new NewLine(
                $p['name'],
                price: Rows::money($p['price'] === '' ? null : $p['price']),
                keeps: $p['keeps'],
            ), OrderRows::products($row['products'] ?? '')),
        ));
        if ($this->last->value instanceof Order) {
            $this->order->id = $this->last->value->id;
        }
    }

    private function arrives(string $shop, ?string $day): void
    {
        $arrived = $this->pipelines->run(
            MarkOrderArrived::class,
            new Arrival($this->order->from($shop)->order->id, $day),
        );
        Assert::isInstanceOf($arrived, Order::class);
    }

    /** @param list<array<string, string>> $rows */
    private function putsAway(array $rows, bool $restToCome): void
    {
        $this->last->value = $this->pipelines->run(PutAwayOrder::class, new PuttingAway(
            $this->order->current(),
            array_map(static fn (array $row): KeptItem => new KeptItem(
                Rows::item($row),
                ($row['line'] ?? '') === '' ? null : (int) $row['line'],
            ), $rows),
            $restToCome,
        ));
        foreach ($this->inventory->items() as $item) {
            $this->last->items[$item->facts->name->asString()] = $item->id;
        }
    }

    /** @param list<OrderView> $views */
    private static function shops(array $views): string
    {
        return implode(', ', array_map(static fn (OrderView $v): string => $v->order->shop, $views));
    }

    /** @param list<OrderLine> $lines */
    private static function names(array $lines): string
    {
        return implode(', ', array_map(static fn (OrderLine $l): string => $l->name, $lines));
    }

    private static function numbers(OrderView $view): string
    {
        return implode(', ', array_map(static fn (Parcel $p): string => $p->number, $view->order->parcels));
    }
}
