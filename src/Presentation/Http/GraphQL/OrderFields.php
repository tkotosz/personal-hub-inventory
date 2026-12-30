<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AddOrder\AddOrder;
use App\Application\AddOrder\Data\NewLine;
use App\Application\AddOrder\Data\NewOrder;
use App\Application\CloseOrder\CloseOrder;
use App\Application\CloseOrder\Data\Closing;
use App\Application\ListClosedOrders\Data\ClosedQuery;
use App\Application\ListClosedOrders\ListClosedOrders;
use App\Application\ListPendingOrders\Data\PendingQuery;
use App\Application\ListPendingOrders\ListPendingOrders;
use App\Application\MarkOrderArrived\Data\Arrival;
use App\Application\MarkOrderArrived\MarkOrderArrived;
use App\Application\MergeOrders\Data\Merging;
use App\Application\MergeOrders\MergeOrders;
use App\Application\PutAwayOrder\Data\KeptItem;
use App\Application\PutAwayOrder\Data\PuttingAway;
use App\Application\PutAwayOrder\PutAwayOrder;
use App\Application\ReceiveOrderMail\Data\GivenMail;
use App\Application\ReceiveOrderMail\Data\MailTaken;
use App\Application\ReceiveOrderMail\ReceiveOrderMail;
use App\Application\ReopenOrder\Data\Reopening;
use App\Application\ReopenOrder\ReopenOrder;
use App\Application\ShowOrder\Data\OrderQuery;
use App\Application\ShowOrder\ShowOrder;
use App\Application\ShowPurchase\Data\PurchaseQuery;
use App\Application\ShowPurchase\ShowPurchase;
use App\Application\UpdateOrder\Data\OrderChange;
use App\Application\UpdateOrder\UpdateOrder;
use App\Application\Views\OrderView;
use App\Application\Views\PurchaseView;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\OrderMail;
use App\Domain\Parcel;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The orders' part of the admin subgraph: each field answered by its use case, an order in the schema's shape. */
final readonly class OrderFields
{
    public function __construct(private Pipelines $pipelines, private Shapes $shapes)
    {
    }

    /** @return array<string, mixed>|null */
    public function order(string $id): ?array
    {
        $view = $this->pipelines->run(ShowOrder::class, new OrderQuery($id));

        return match (true) {
            $view instanceof OrderView => $this->shape($view),
            $view instanceof NotFound => null,
            $view instanceof BrokenPipe => throw new RuntimeException(
                'The order could not be read',
                0,
                $view->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    public function pending(): array
    {
        $pending = $this->pipelines->run(ListPendingOrders::class, new PendingQuery());
        if ($pending instanceof BrokenPipe) {
            throw new RuntimeException('The orders could not be read', 0, $pending->exception);
        }

        return [
            'orders' => array_map($this->shape(...), $pending->orders),
            'mailsWaiting' => $pending->mailsWaiting,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function closed(array $args): array
    {
        [$first, $offset] = Arguments::paging($args);
        $page = $this->pipelines->run(ListClosedOrders::class, new ClosedQuery($first, $offset));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The orders could not be read', 0, $page->exception);
        }

        return Shapes::connection(
            array_map($this->shape(...), $page->orders),
            $page->hasNextPage,
            $page->totalCount,
            $offset,
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function readMail(array $args): array
    {
        $input = Arguments::input($args);
        $taken = $this->pipelines->run(ReceiveOrderMail::class, new GivenMail(
            Arguments::string($input, 'messageId') ?? '',
            Arguments::string($input, 'sender') ?? '',
            Arguments::string($input, 'address') ?? '',
            Arguments::string($input, 'subject') ?? '',
            Arguments::string($input, 'text') ?? '',
            Arguments::strings($input, 'attachments'),
            Arguments::string($input, 'receivedAt') ?? '',
        ));

        return match (true) {
            $taken instanceof MailTaken => ['taken' => $taken->value, 'userErrors' => []],
            $taken instanceof InvalidInput => ['taken' => null, 'userErrors' => Shapes::userErrors($taken)],
            $taken instanceof BrokenPipe => throw new RuntimeException(
                'The mail could not be kept',
                0,
                $taken->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function add(array $args): array
    {
        $input = Arguments::input($args);

        return $this->payload($this->pipelines->run(AddOrder::class, new NewOrder(
            Arguments::purchase($input),
            Arguments::string($input, 'expectedOn'),
            array_map(static fn (array $product): NewLine => new NewLine(
                Arguments::string($product, 'name') ?? '',
                Arguments::int($product, 'quantity'),
                Arguments::money($product, 'price'),
                Arguments::bool($product, 'keeps'),
                Arguments::string($product, 'category'),
            ), Arguments::inputs($input, 'products')),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function update(array $args): array
    {
        $input = Arguments::input($args);

        return $this->payload($this->pipelines->run(UpdateOrder::class, new OrderChange(
            self::id($args),
            Arguments::purchase($input),
            Arguments::string($input, 'expectedOn'),
            Arguments::given($input),
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function putAway(array $args): array
    {
        $input = Arguments::input($args);

        return $this->payload($this->pipelines->run(PutAwayOrder::class, new PuttingAway(
            Arguments::string($input, 'orderId') ?? '',
            array_map(static fn (array $kept): KeptItem => new KeptItem(
                Arguments::item(Arguments::input($kept, 'item')),
                Arguments::int($kept, 'line'),
            ), Arguments::inputs($input, 'items')),
            Arguments::bool($input, 'restToCome') ?? false,
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function arrived(array $args): array
    {
        return $this->payload($this->pipelines->run(
            MarkOrderArrived::class,
            new Arrival(self::id($args), Arguments::string($args, 'on')),
        ));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function close(array $args): array
    {
        return $this->payload($this->pipelines->run(
            CloseOrder::class,
            new Closing(self::id($args), Arguments::string($args, 'as') ?? ''),
        ));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function reopen(array $args): array
    {
        return $this->payload($this->pipelines->run(ReopenOrder::class, new Reopening(self::id($args))));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function merge(array $args): array
    {
        return $this->payload($this->pipelines->run(
            MergeOrders::class,
            new Merging(self::id($args), Arguments::string($args, 'into') ?? ''),
        ));
    }

    /** @return array<string, mixed> an InventoryOrderPayload: the order's page, or the user errors */
    private function payload(Order|NotFound|NotAllowed|InvalidInput|BrokenPipe $result): array
    {
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException('The order could not be saved', 0, $result->exception);
        }

        return $result instanceof Order
            ? ['order' => $this->order($result->id), 'userErrors' => []]
            : ['order' => null, 'userErrors' => Shapes::userErrors($result)];
    }

    /** @return array<string, mixed> */
    private function shape(OrderView $view): array
    {
        $order = $view->order;
        $products = [];
        foreach ($order->lines as $line => $product) {
            $products[] = self::product($product, $line);
        }

        return [
            'id' => $order->id,
            'shop' => $order->shop,
            'orderNumber' => $order->orderNumber,
            'orderedOn' => $order->orderedOn->iso,
            'expectedOn' => $order->expectedOn?->iso,
            'dueOn' => $order->dueOn()?->iso,
            'arrivedOn' => $order->arrivedOn()?->iso,
            'status' => $order->status()->value,
            'isLate' => $view->isLate,
            'needsLook' => $order->needsLook,
            'total' => Shapes::money($order->total),
            'products' => $products,
            'parcels' => array_map(self::parcel(...), $order->parcels),
            'mails' => array_map(self::mail(...), $order->mails),
            'isStray' => $order->isStray(),
            // read as its page is, only when asked for
            'mayBelongTo' => fn (): array => array_values(array_filter(
                array_map(fn (Order $o): ?array => $this->order($o->id), $view->mayBelongTo),
                static fn (?array $o): bool => $o !== null,
            )),
            'purchase' => fn (): ?array => $order->purchaseId === null ? null : $this->purchase($order->purchaseId),
            'closedAt' => $order->closedAt === null ? null : Shapes::time($order->closedAt),
            'createdAt' => $order->createdAt === null ? null : Shapes::time($order->createdAt),
            'updatedAt' => $order->updatedAt === null ? null : Shapes::time($order->updatedAt),
        ];
    }

    /** @return array<string, mixed>|null */
    private function purchase(string $id): ?array
    {
        $view = $this->pipelines->run(ShowPurchase::class, new PurchaseQuery($id));

        return match (true) {
            $view instanceof PurchaseView => $this->shapes->purchase($view),
            $view instanceof NotFound => null,
            $view instanceof BrokenPipe => throw new RuntimeException(
                'The purchase could not be read',
                0,
                $view->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private static function product(OrderLine $product, int $line): array
    {
        return [
            'line' => $line,
            'name' => $product->name,
            'quantity' => $product->quantity,
            'price' => Shapes::money($product->price),
            'keeps' => $product->keeps,
            'category' => $product->category,
            'putAway' => $product->putAway,
        ];
    }

    /** @return array<string, mixed> */
    private static function parcel(Parcel $parcel): array
    {
        $text = static fn (string $text): ?string => $text === '' ? null : $text;

        return [
            'number' => $text($parcel->number),
            'courier' => $text($parcel->courier),
            'status' => $parcel->status->value,
            'expectedOn' => $parcel->expectedOn?->iso,
            'pickupPlace' => $text($parcel->pickupPlace),
            'pickupCode' => $text($parcel->pickupCode),
            'pickupLastDay' => $parcel->pickupLastDay?->iso,
            'deliveredOn' => $parcel->deliveredOn?->iso,
            'toldAt' => Shapes::time($parcel->toldAt),
        ];
    }

    /** @return array<string, mixed> */
    private static function mail(OrderMail $mail): array
    {
        return [
            'messageId' => $mail->id,
            'subject' => $mail->subject,
            'sender' => $mail->sender,
            'kind' => strtoupper($mail->kind->value),
            'receivedAt' => Shapes::time($mail->receivedAt),
        ];
    }

    /** @param array<string, mixed> $args */
    private static function id(array $args): string
    {
        return Arguments::string($args, 'id') ?? '';
    }
}
