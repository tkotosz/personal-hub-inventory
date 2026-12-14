<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\CreatePurchase\CreatePurchase;
use App\Application\CreatePurchase\Data\NewPurchase;
use App\Application\ItemsOfMatter\Data\MatterItems;
use App\Application\ItemsOfMatter\Data\MatterItemsQuery;
use App\Application\ItemsOfMatter\ItemsOfMatter;
use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ListItems;
use App\Application\MarkItemGone\Data\Going;
use App\Application\MarkItemGone\MarkItemGone;
use App\Application\Shared\ItemInput;
use App\Application\Shared\MoneyInput;
use App\Application\Shared\PurchaseInput;
use App\Application\UpdateItem\Data\ItemChange;
use App\Application\UpdateItem\UpdateItem;
use App\Application\Views\ItemFilter;
use App\Application\Views\ItemStatusFilter;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the arguments made into the use cases' commands (an update's fields
 * given, null ones included, told apart from those left out), and each result and error answered
 * in GraphQL's shape (user errors with their path and code, GraphQL errors).
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    public function testAPurchaseAndItsItemsAreTheCommand(): void
    {
        $create = StandIn::giving(new InvalidInput('INVALID_MONEY', ['input', 'items', '0', 'price', 'amount'], 'No.'));

        $answer = self::send(self::query(
            'mutation { createPurchase(input: { shop: "bike-shop.example", orderedOn: "2026-12-02", '
            . 'total: { amount: "52 480" }, matterIds: ["0193aaaa-0000-7000-8000-000000000001"], '
            . 'items: [{ name: "Pedals", quantity: 2, price: { amount: "34.99", currency: "EUR" }, '
            . 'warrantyMonths: 24 }] }) '
            . '{ purchase { id } userErrors { path code message } } }',
        ), [CreatePurchase::class => $create]);

        self::assertEquals(new NewPurchase(
            new PurchaseInput('bike-shop.example', null, null, '2026-12-02', new MoneyInput('52 480')),
            [new ItemInput('Pedals', quantity: 2, price: new MoneyInput('34.99', 'EUR'), warrantyMonths: 24)],
            ['0193aaaa-0000-7000-8000-000000000001'],
        ), $create->received());
        self::assertSame(['data' => ['createPurchase' => [
            'purchase' => null,
            'userErrors' => [[
                'path' => ['input', 'items', '0', 'price', 'amount'],
                'code' => 'INVALID_MONEY',
                'message' => 'No.',
            ]],
        ]]], Responses::json($answer));
    }

    public function testAnUpdateNamesTheFieldsGivenNullOnesToo(): void
    {
        $update = StandIn::giving(new NotFound('01a27107-0000-7000-8000-000000000001'));

        $answer = self::send(self::query(
            'mutation { updateItem(id: "01a27107-0000-7000-8000-000000000001", '
            . 'input: { brand: "Bosch", location: null }) { item { id } userErrors { path code } } }',
        ), [UpdateItem::class => $update]);

        self::assertEquals(
            new ItemChange(
                '01a27107-0000-7000-8000-000000000001',
                new ItemInput(brand: 'Bosch'),
                ['brand', 'location'],
            ),
            $update->received(),
        );
        self::assertSame(
            ['data' => ['updateItem' => ['item' => null, 'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']]]]],
            Responses::json($answer),
        );
    }

    public function testGoneWithAnAmountAndANotAllowedChange(): void
    {
        $gone = StandIn::giving(new NotAllowed('ALREADY_GONE', 'Gone already.'));

        $answer = self::send(self::query(
            'mutation { markItemGone(input: { itemId: "i1", status: SOLD, on: "2026-12-10", '
            . 'amount: { amount: "30000" } }) { item { id } userErrors { path code message } } }',
        ), [MarkItemGone::class => $gone]);

        self::assertEquals(new Going('i1', 'SOLD', '2026-12-10', new MoneyInput('30000')), $gone->received());
        self::assertSame(['data' => ['markItemGone' => [
            'item' => null,
            'userErrors' => [['path' => [], 'code' => 'ALREADY_GONE', 'message' => 'Gone already.']],
        ]]], Responses::json($answer));
    }

    public function testAFilterIsTheQueryAndTheStatusDefaultsToInUse(): void
    {
        $list = StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ReadItemPage'));

        $answer = self::send(
            self::query('{ items(filter: { location: "garage", query: "bag" }, first: 5) { totalCount } }'),
            [ListItems::class => $list],
        );

        self::assertEquals(
            new ItemsQuery(new ItemFilter(null, ItemStatusFilter::InUse, 'garage', 'bag'), 5, 0, false),
            $list->received(),
        );
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json, 'a store that is down is a GraphQL error');
    }

    public function testAMatterTheGatewayAsksForIsAnsweredWithItsItems(): void
    {
        $items = StandIn::giving(new MatterItems([]));

        $answer = self::send(self::query(
            'query($r: [_Any!]!) { _entities(representations: $r) { ... on Matter { id inventoryItems { id } } } }',
            ['r' => [['__typename' => 'Matter', 'id' => '0193aaaa-0000-7000-8000-000000000001']]],
        ), [ItemsOfMatter::class => $items]);

        self::assertEquals(new MatterItemsQuery('0193aaaa-0000-7000-8000-000000000001'), $items->received());
        self::assertSame(
            ['data' => ['_entities' => [['id' => '0193aaaa-0000-7000-8000-000000000001', 'inventoryItems' => []]]]],
            Responses::json($answer),
        );
    }

    public function testABodyThatIsNoGraphQLRequestIs400(): void
    {
        $answer = self::send(Requests::json('/graphql/admin', ['nothing' => 'here']), []);

        self::assertSame(400, Responses::status($answer));
        self::assertSame(
            ['errors' => [['message' => 'Expected a JSON body with a "query" string.']]],
            Responses::json($answer),
        );
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): ResponseInterface
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted || $answer instanceof BrokenPipe) {
            throw new LogicException('The endpoint did not answer the request');
        }

        return $answer;
    }
}
