<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ChooseSitePhoto\ChooseSitePhoto;
use App\Application\ChooseSitePhoto\Data\SitePhotoChoice;
use App\Application\CreatePurchase\CreatePurchase;
use App\Application\CreatePurchase\Data\NewPurchase;
use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ListItems;
use App\Application\MarkItemGone\Data\Going;
use App\Application\MarkItemGone\MarkItemGone;
use App\Application\Shared\ItemInput;
use App\Application\Shared\MoneyInput;
use App\Application\Shared\PurchaseInput;
use App\Application\Shared\WeightInput;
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
            . 'total: { amount: "52 480" }, '
            . 'items: [{ name: "Pedals", quantity: 2, price: { amount: "34.99", currency: "EUR" }, '
            . 'warrantyMonths: 24 }] }) '
            . '{ purchase { id } userErrors { path code message } } }',
        ), [CreatePurchase::class => $create]);

        self::assertEquals(new NewPurchase(
            new PurchaseInput('bike-shop.example', null, null, '2026-12-02', new MoneyInput('52 480')),
            [new ItemInput('Pedals', quantity: 2, price: new MoneyInput('34.99', 'EUR'), warrantyMonths: 24)],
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
            . 'input: { brand: "Bosch", location: null, weight: { grams: 940, from: MAKER }, about: "Quiet", '
            . 'officialLink: "https://bosch.example" }) { item { id } userErrors { path code } } }',
        ), [UpdateItem::class => $update]);

        self::assertEquals(
            new ItemChange(
                '01a27107-0000-7000-8000-000000000001',
                new ItemInput(brand: 'Bosch', weight: new WeightInput(940, 'MAKER'), about: 'Quiet'),
                ['brand', 'location', 'weight', 'about', 'officialLink'],
                officialLink: 'https://bosch.example',
            ),
            $update->received(),
        );
        self::assertSame(
            ['data' => ['updateItem' => ['item' => null, 'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']]]]],
            Responses::json($answer),
        );
    }

    public function testThePhotoForTheSiteChosenAndTakenAway(): void
    {
        $choose = StandIn::giving(new InvalidInput('NOT_A_PHOTO', ['entryId'], 'No photo.'));

        $answer = self::send(self::query(
            'mutation { chooseSitePhoto(itemId: "i1", entryId: "e1") { item { id } userErrors { path code } } }',
        ), [ChooseSitePhoto::class => $choose]);

        self::assertEquals(new SitePhotoChoice('i1', 'e1'), $choose->received());
        self::assertSame(['data' => ['chooseSitePhoto' => [
            'item' => null,
            'userErrors' => [['path' => ['entryId'], 'code' => 'NOT_A_PHOTO']],
        ]]], Responses::json($answer));

        foreach (['', ', entryId: null'] as $none) {
            $choose = StandIn::giving(new NotFound('i1'));
            self::send(
                self::query("mutation { chooseSitePhoto(itemId: \"i1\"$none) { userErrors { code } } }"),
                [ChooseSitePhoto::class => $choose],
            );
            self::assertEquals(new SitePhotoChoice('i1', null), $choose->received());
        }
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
