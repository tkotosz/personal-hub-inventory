<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AddOrder\AddOrder;
use App\Application\AddOrder\Data\NewLine;
use App\Application\AddOrder\Data\NewOrder;
use App\Application\CloseOrder\CloseOrder;
use App\Application\CloseOrder\Data\Closing;
use App\Application\ListPendingOrders\Data\PendingOrders;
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
use App\Application\Shared\ItemInput;
use App\Application\Shared\MoneyInput;
use App\Application\Shared\PurchaseInput;
use App\Application\UpdateOrder\Data\OrderChange;
use App\Application\UpdateOrder\UpdateOrder;
use App\Application\Views\OrderView;
use App\Domain\Day;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\OrderMail;
use App\Domain\OrderMailKind;
use App\Domain\Parcel;
use App\Domain\ParcelStatus;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** A port test: the orders' fields of the GraphQL endpoint, stand-ins in place of their use cases. */
final class OrdersGraphQLTest extends TestCase
{
    /** @param class-string $useCase */
    #[DataProvider('changes')]
    public function testAChangeIsTheCommandAndARefusalAUserError(string $field, string $useCase, object $command): void
    {
        $standIn = StandIn::giving(new NotAllowed('NOT_NOW', 'No.'));

        $answer = self::send(
            "mutation { $field { order { id } userErrors { path code message } } }",
            $useCase,
            $standIn,
        );

        self::assertEquals($command, $standIn->received());
        self::assertSame(
            ['order' => null, 'userErrors' => [['path' => [], 'code' => 'NOT_NOW', 'message' => 'No.']]],
            self::field($answer, explode('(', $field)[0]),
        );
    }

    /** @return iterable<string, array{string, class-string, object}> */
    public static function changes(): iterable
    {
        yield 'added' => [
            'addOrder(input: { shop: "Lamp Store", orderedOn: "2026-12-10", expectedOn: "2026-12-16", '
            . 'total: { amount: "12990" }, products: [{ name: "Oil", quantity: 2, keeps: false, '
            . 'price: { amount: "9", currency: "EUR" }, category: "Garage" }, { name: "Lamp" }] })',
            AddOrder::class,
            new NewOrder(
                new PurchaseInput('Lamp Store', orderedOn: '2026-12-10', total: new MoneyInput('12990')),
                '2026-12-16',
                [new NewLine('Oil', 2, new MoneyInput('9', 'EUR'), false, 'Garage'), new NewLine('Lamp')],
            ),
        ];
        yield 'corrected' => [
            'updateOrder(id: "o1", input: { shop: "Lamps", expectedOn: null })',
            UpdateOrder::class,
            new OrderChange('o1', new PurchaseInput('Lamps'), null, ['shop', 'expectedOn']),
        ];
        yield 'arrived' => [
            'markOrderArrived(id: "o1", on: "2026-12-13")',
            MarkOrderArrived::class,
            new Arrival('o1', '2026-12-13'),
        ];
        yield 'put away' => [
            'putAwayOrder(input: { orderId: "o1", restToCome: true, '
            . 'items: [{ line: 1, item: { name: "Lamp" } }, { item: { name: "Bulb" } }] })',
            PutAwayOrder::class,
            new PuttingAway('o1', [
                new KeptItem(new ItemInput('Lamp'), 1),
                new KeptItem(new ItemInput('Bulb')),
            ], true),
        ];
        yield 'closed' => ['closeOrder(id: "o1", as: NEVER_CAME)', CloseOrder::class, new Closing('o1', 'NEVER_CAME')];
        yield 'opened again' => ['reopenOrder(id: "o1")', ReopenOrder::class, new Reopening('o1')];
        yield 'merged' => ['mergeOrder(id: "o1", into: "o2")', MergeOrders::class, new Merging('o1', 'o2')];
    }

    public function testAMailIsTheCommand(): void
    {
        $standIn = StandIn::giving(MailTaken::Waiting);

        $answer = self::send(
            'mutation { readOrderMail(input: { messageId: "m1", sender: "Bike Shop", address: "post@shop.example", '
            . 'subject: "Order", text: "Hi", attachments: ["a.pdf"], receivedAt: "2026-12-14T08:00:00.000Z" }) '
            . '{ taken userErrors { code } } }',
            ReceiveOrderMail::class,
            $standIn,
        );

        self::assertEquals(
            new GivenMail('m1', 'Bike Shop', 'post@shop.example', 'Order', 'Hi', ['a.pdf'], '2026-12-14T08:00:00.000Z'),
            $standIn->received(),
        );
        self::assertSame(['taken' => 'WAITING', 'userErrors' => []], self::field($answer, 'readOrderMail'));
    }

    public function testAMailRefused(): void
    {
        $answer = self::send(
            'mutation { readOrderMail(input: { messageId: "", receivedAt: "" }) { taken userErrors { code path } } }',
            ReceiveOrderMail::class,
            StandIn::giving(new InvalidInput('INVALID_ID', ['input', 'messageId'], 'No.')),
        );

        self::assertSame(
            ['taken' => null, 'userErrors' => [['code' => 'INVALID_ID', 'path' => ['input', 'messageId']]]],
            self::field($answer, 'readOrderMail'),
        );
    }

    public function testAnOrderInTheSchemasShape(): void
    {
        $day = Day::from('2026-12-10') ?? throw new LogicException('No day');
        $at = new DateTimeImmutable('2026-12-10T09:00:00Z');
        $order = new Order(
            'o1',
            'Bike Shop',
            null,
            $day,
            lines: [new OrderLine('Pedals')],
            parcels: [new Parcel('SP1', '', ParcelStatus::Shipped, $day, '', '', null, true, null, $at)],
            mails: [new OrderMail('m1', 'Order', 'Bike Shop', OrderMailKind::OutForDelivery, $at)],
            createdAt: $at,
            updatedAt: $at,
        );

        $answer = self::send(
            '{ pendingOrders { mailsWaiting orders { shop status isLate dueOn arrivedOn isStray mayBelongTo { id } '
            . 'purchase { id } products { line name keeps price { amount } } parcels { number courier status } '
            . 'mails { messageId kind receivedAt } createdAt } } }',
            ListPendingOrders::class,
            StandIn::giving(new PendingOrders([OrderView::of($order, [$order], $day->plusDays(3))], 2)),
        );

        self::assertSame(['mailsWaiting' => 2, 'orders' => [[
            'shop' => 'Bike Shop',
            'status' => 'SHIPPED',
            'isLate' => true,
            'dueOn' => '2026-12-10',
            'arrivedOn' => null,
            'isStray' => false,
            'mayBelongTo' => [],
            'purchase' => null,
            'products' => [['line' => 0, 'name' => 'Pedals', 'keeps' => true, 'price' => null]],
            'parcels' => [['number' => 'SP1', 'courier' => null, 'status' => 'SHIPPED']],
            'mails' => [
                ['messageId' => 'm1', 'kind' => 'OUT_FOR_DELIVERY', 'receivedAt' => '2026-12-10T09:00:00.000Z'],
            ],
            'createdAt' => '2026-12-10T09:00:00.000Z',
        ]]], self::field($answer, 'pendingOrders'));
    }

    private static function field(ResponseInterface $answer, string $name): mixed
    {
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayNotHasKey('errors', $json);
        self::assertIsArray($json['data'] ?? null);

        return $json['data'][$name] ?? null;
    }

    /** @param class-string $useCase */
    private static function send(string $query, string $useCase, StandIn $standIn): ResponseInterface
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with([$useCase => $standIn]),
        ]);
        $answer = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class)(
            Requests::json('/graphql/admin', ['query' => $query]),
        );
        if ($answer instanceof NotAccepted || $answer instanceof BrokenPipe) {
            throw new LogicException('The endpoint did not answer the request');
        }

        return $answer;
    }
}
