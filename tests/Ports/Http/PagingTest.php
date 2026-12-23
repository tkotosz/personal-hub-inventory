<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ListItems\Data\ItemsQuery;
use App\Application\ListItems\ListItems;
use App\Application\Views\ItemFilter;
use App\Application\Views\ItemPage;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * The lists' paging: the `endCursor` a page answers, given back as `after`, gives the next page
 * (through the booted kernel, on the in-memory inventory), and a cursor that is not ours starts
 * again from the first page (the use case replaced by a stand-in).
 */
final class PagingTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function lists(): iterable
    {
        yield 'items' => [
            'mutation($name: String!) { createItem(input: { name: $name }) { userErrors { code } } }',
            'items',
            'name',
        ];
        yield 'purchases' => [
            'mutation($name: String!) { createPurchase(input: { shop: $name, orderedOn: "2026-12-02" }) '
                . '{ userErrors { code } } }',
            'purchases',
            'shop',
        ];
    }

    #[DataProvider('lists')]
    public function testTheEndCursorAsksForTheNextPage(string $create, string $list, string $label): void
    {
        $kernel = TestContainer::kernel();
        foreach (['Pedals', 'Chain', 'Saddle'] as $name) {
            $kernel->handle(self::request($create, ['name' => $name]));
        }

        $first = self::page($kernel, $list, $label, null);
        $second = self::page($kernel, $list, $label, $first['endCursor']);

        self::assertCount(2, $first['labels']);
        self::assertTrue($first['hasNextPage']);
        self::assertCount(1, $second['labels']);
        self::assertFalse($second['hasNextPage']);
        self::assertNull($second['endCursor']);
        self::assertEqualsCanonicalizing(
            ['Pedals', 'Chain', 'Saddle'],
            [...$first['labels'], ...$second['labels']],
        );
    }

    public function testACursorThatIsNotOursStartsAtTheFirstPage(): void
    {
        $list = StandIn::giving(new ItemPage([], false, 0));
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([ListItems::class => $list]),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);

        $answer = $endpoint(self::request('{ items(first: 2, after: "not a cursor") { totalCount } }'));

        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }
        self::assertEquals(new ItemsQuery(new ItemFilter(), 2, 0), $list->received());
    }

    /** @return array{labels: list<string>, hasNextPage: bool, endCursor: ?string} two of the list at most */
    private static function page(Kernel $kernel, string $list, string $label, ?string $after): array
    {
        $json = Responses::json($kernel->handle(self::request(
            "query(\$after: String) { $list(first: 2, after: \$after) "
            . "{ nodes { $label } pageInfo { hasNextPage endCursor } } }",
            ['after' => $after],
        )));
        $data = is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];
        $page = is_array($data[$list] ?? null) ? $data[$list] : [];
        $info = is_array($page['pageInfo'] ?? null) ? $page['pageInfo'] : [];
        $labels = [];
        foreach (is_array($page['nodes'] ?? null) ? $page['nodes'] : [] as $node) {
            $labels[] = is_array($node) && is_string($node[$label] ?? null) ? $node[$label] : '';
        }

        return [
            'labels' => $labels,
            'hasNextPage' => ($info['hasNextPage'] ?? null) === true,
            'endCursor' => is_string($info['endCursor'] ?? null) ? $info['endCursor'] : null,
        ];
    }

    /** @param array<string, mixed> $variables */
    private static function request(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }
}
