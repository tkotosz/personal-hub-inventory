<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Presentation\Http\GraphQL\AdminSubgraph;
use App\Tests\TestContainer;
use GraphQL\Error\Error;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\Parser;
use GraphQL\Validator\DocumentValidator;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

use function Safe\file_get_contents;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores (the in-memory inventory, the clock at 2026-12-14 09:00
 * in Budapest, ids counted from 1): the contract's endpoints, a purchase made and read through
 * GraphQL as Claude's tools and the admin app do, matters' entity, and the tool file against the
 * schema. The rules are the features'.
 */
final class ApplicationTest extends TestCase
{
    private const string MATTER = '0193aaaa-0000-7000-8000-000000000001';

    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = $kernel->handle(Requests::get('/metrics'));
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("inventory_outbox_pending 0\n", (string) $metrics->getBody());
        self::assertStringContainsString("inventory_items_in_use 0\n", (string) $metrics->getBody());
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "inventory_find"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testAPurchaseFromAnOrderEmailIsReadBack(): void
    {
        $kernel = TestContainer::kernel();
        $made = self::query($kernel, <<<'GRAPHQL'
            mutation($matter: ID!) {
              createPurchase(input: {
                shop: "bike-shop.example", seller: "Pedal Partner Kft.", orderNumber: "BS-104422",
                orderedOn: "2026-12-02", total: { amount: "52480" }, matterIds: [$matter],
                items: [
                  { name: "Pedals", category: "Bikepacking", price: { amount: "24990" }, warrantyMonths: 24 },
                  { name: "Frame bag", price: { amount: "34.99", currency: "eur" }, returnBy: "2026-12-16" }
                ]
              }) {
                purchase { id total { amount currency } items { id name } }
                userErrors { code }
              }
            }
            GRAPHQL, ['matter' => self::MATTER]);
        // ids in the order made: the purchase, Pedals, its new category, Frame bag
        $pedals = '01a27107-0000-7000-8000-000000000002';

        $item = self::query($kernel, <<<'GRAPHQL'
            query($id: ID!) {
              item(id: $id) {
                name acquiredOn warrantyUntil category { name itemCount } price { amount currency }
                purchase { shop seller items { name } }
                matterLinks { matterId matter { id } }
                nextReminderAt
              }
              warrantiesEnding(withinDays: 30) { kind date daysLeft item { name } }
              itemSpending(groupBy: CATEGORY) { category { name } totals { amount currency } itemCount }
            }
            GRAPHQL, ['id' => $pedals]);

        self::assertSame(['data' => ['createPurchase' => [
            'purchase' => [
                'id' => '01a27107-0000-7000-8000-000000000001',
                'total' => ['amount' => '52480.00', 'currency' => 'HUF'],
                'items' => [
                    ['id' => $pedals, 'name' => 'Pedals'],
                    ['id' => '01a27107-0000-7000-8000-000000000004', 'name' => 'Frame bag'],
                ],
            ],
            'userErrors' => [],
        ]]], Responses::json($made));
        self::assertSame(['data' => [
            'item' => [
                'name' => 'Pedals',
                'acquiredOn' => '2026-12-02',
                'warrantyUntil' => '2028-12-02',
                'category' => ['name' => 'Bikepacking', 'itemCount' => 1],
                'price' => ['amount' => '24990.00', 'currency' => 'HUF'],
                'purchase' => [
                    'shop' => 'bike-shop.example',
                    'seller' => 'Pedal Partner Kft.',
                    'items' => [['name' => 'Pedals'], ['name' => 'Frame bag']],
                ],
                'matterLinks' => [['matterId' => self::MATTER, 'matter' => ['id' => self::MATTER]]],
                'nextReminderAt' => '2028-11-02T08:00:00.000Z',
            ],
            'warrantiesEnding' => [
                ['kind' => 'RETURN', 'date' => '2026-12-16', 'daysLeft' => 2, 'item' => ['name' => 'Frame bag']],
            ],
            'itemSpending' => [
                [
                    'category' => ['name' => 'Bikepacking'],
                    'totals' => [['amount' => '24990.00', 'currency' => 'HUF']],
                    'itemCount' => 1,
                ],
                ['category' => null, 'totals' => [['amount' => '34.99', 'currency' => 'EUR']], 'itemCount' => 1],
            ],
        ]], Responses::json($item));
    }

    public function testMattersEntityHasItsItems(): void
    {
        $kernel = TestContainer::kernel();
        self::query($kernel, 'mutation($m: ID!) { createItem(input: { name: "Dishwasher", matterIds: [$m] }) '
            . '{ userErrors { code } } }', ['m' => self::MATTER]);

        $answer = self::query(
            $kernel,
            'query($r: [_Any!]!) { _entities(representations: $r) { ... on Matter { id inventoryItems { name } } } }',
            ['r' => [
                ['__typename' => 'Matter', 'id' => self::MATTER],
                ['__typename' => 'Matter', 'id' => '0193aaaa-0000-7000-8000-000000000099'],
            ]],
        );

        self::assertSame(['data' => ['_entities' => [
            ['id' => self::MATTER, 'inventoryItems' => [['name' => 'Dishwasher']]],
            ['id' => '0193aaaa-0000-7000-8000-000000000099', 'inventoryItems' => []],
        ]]], Responses::json($answer));
    }

    public function testARefusedInputIsAUserError(): void
    {
        $answer = self::query(
            TestContainer::kernel(),
            'mutation { createPurchase(input: { shop: "bike-shop.example", orderedOn: "2026-12-02", '
            . 'items: [{ name: "Pedals" }, { name: "Cleats", price: { amount: "abc" } }] }) '
            . '{ purchase { id } userErrors { path code message } } }',
        );

        self::assertSame(['data' => ['createPurchase' => [
            'purchase' => null,
            'userErrors' => [[
                'path' => ['input', 'items', '1', 'price', 'amount'],
                'code' => 'INVALID_MONEY',
                'message' => 'An amount is a number with at most two decimals, not negative: 24.99, 412300.',
            ]],
        ]]], Responses::json($answer));
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $json = Responses::json(self::query(TestContainer::kernel(), '{ _service { sdl } }'));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['data']['_service'] ?? null);
        self::assertIsString($json['data']['_service']['sdl'] ?? null);
        self::assertStringContainsString('type Item @key(fields: "id")', $json['data']['_service']['sdl']);
        self::assertStringContainsString('type Matter @key(fields: "id")', $json['data']['_service']['sdl']);
    }

    /**
     * Each tool is an operation this subgraph answers on its own, so the gateway keeps it whether
     * or not matters is composed.
     */
    public function testEveryToolIsAnsweredByThisSubgraphAlone(): void
    {
        $schema = TestContainer::create()->get(AdminSubgraph::class)->subgraph()->schema();
        $tools = Parser::parse(file_get_contents(dirname(__DIR__, 2) . '/mcp-tools/admin.graphql'));
        $names = [];
        foreach ($tools->definitions as $definition) {
            self::assertInstanceOf(OperationDefinitionNode::class, $definition);
            $names[] = $definition->name?->value;
        }

        $problems = array_filter(
            array_map(static fn (Error $e): string => $e->getMessage(), DocumentValidator::validate($schema, $tools)),
            static fn (string $message): bool => !str_contains($message, '"@mcpTool"'),
        );

        self::assertSame([], array_values($problems));
        self::assertCount(15, $names);
    }

    /** @param array<string, mixed> $variables */
    private static function query(Kernel $kernel, string $query, array $variables = []): ResponseInterface
    {
        return $kernel->handle(Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]));
    }
}
