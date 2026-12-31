<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AddToKit\AddToKit;
use App\Application\AddToKit\Data\KitAddition;
use App\Application\DeleteKit\Data\KitDeletion;
use App\Application\DeleteKit\DeleteKit;
use App\Application\SaveKit\Data\KitWriting;
use App\Application\SaveKit\SaveKit;
use App\Application\Shared\KitBagInput;
use App\Application\Shared\KitGroupInput;
use App\Application\Shared\KitInput;
use App\Application\Shared\KitLineInput;
use App\Application\Shared\WeightInput;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** A port test: the kits' fields of the GraphQL endpoint, stand-ins in place of their use cases. */
final class KitsGraphQLTest extends TestCase
{
    public function testAKitWholeIsTheCommand(): void
    {
        $standIn = StandIn::giving(new NotAllowed('KIT_CHANGED', 'No.'));

        $answer = self::send(
            'mutation { saveKit(id: "k1", version: 3, input: { name: "Weekend", text: "Light", describesItemId: "i9", '
            . 'facts: [{ name: "Frame", value: "Steel" }], variants: ["Summer"], '
            . 'bags: [{ name: "Seat pack", liters: 11, itemId: "i2" }], groups: [{ name: "Sleeping", lines: ['
            . '{ itemId: "i1", part: "poles", weight: { grams: 350, from: SCALE }, bag: "Seat pack", isWorn: true }, '
            . '{ name: "Pills", brand: "B", model: "M", quantity: 2, variant: "Summer", isPrivate: true, note: "N" }'
            . '] }, { name: "Empty" }] }) { kit { id } userErrors { path code } } }',
            SaveKit::class,
            $standIn,
        );

        self::assertEquals(new KitWriting(new KitInput(
            'Weekend',
            'Light',
            'i9',
            [['Frame', 'Steel']],
            ['Summer'],
            [new KitBagInput('Seat pack', 11.0, 'i2')],
            [
                new KitGroupInput('Sleeping', [
                    new KitLineInput(
                        'i1',
                        weight: new WeightInput(350, 'SCALE'),
                        bag: 'Seat pack',
                        part: 'poles',
                        isWorn: true,
                    ),
                    new KitLineInput(
                        null,
                        'Pills',
                        'B',
                        'M',
                        quantity: 2,
                        variant: 'Summer',
                        isPrivate: true,
                        note: 'N',
                    ),
                ]),
                new KitGroupInput('Empty'),
            ],
        ), 'k1', 3), $standIn->received());
        self::assertSame(
            ['data' => ['saveKit' => ['kit' => null, 'userErrors' => [['path' => [], 'code' => 'KIT_CHANGED']]]]],
            $answer,
        );
    }

    public function testOneThingAddedIsTheCommand(): void
    {
        $standIn = StandIn::giving(new InvalidInput('ALREADY_IN_KIT', ['input', 'line', 'itemId'], 'No.'));

        $answer = self::send(
            'mutation { addToKit(input: { kitId: "k1", group: "Kitchen", line: { itemId: "i1" } }) '
            . '{ kit { id } userErrors { path code } } }',
            AddToKit::class,
            $standIn,
        );

        self::assertEquals(new KitAddition('k1', 'Kitchen', new KitLineInput('i1')), $standIn->received());
        self::assertSame(['data' => ['addToKit' => [
            'kit' => null,
            'userErrors' => [['path' => ['input', 'line', 'itemId'], 'code' => 'ALREADY_IN_KIT']],
        ]]], $answer);
    }

    public function testAKitDeletedIsTheCommand(): void
    {
        $standIn = StandIn::giving(new NotFound('k1', 'No such kit'));

        $answer = self::send(
            'mutation { deleteKit(id: "k1") { deletedKitId userErrors { path code } } }',
            DeleteKit::class,
            $standIn,
        );

        self::assertEquals(new KitDeletion('k1'), $standIn->received());
        self::assertSame(['data' => ['deleteKit' => [
            'deletedKitId' => null,
            'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']],
        ]]], $answer);
    }

    /** @param class-string $useCase */
    private static function send(string $query, string $useCase, StandIn $standIn): mixed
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

        return Responses::json($answer);
    }
}
