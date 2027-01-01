<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddToKit\AddToKit;
use App\Application\AddToKit\Data\KitAddition;
use App\Application\DeleteKit\Data\KitDeletion;
use App\Application\DeleteKit\DeleteKit;
use App\Application\ListKits\Data\KitList;
use App\Application\ListKits\Data\KitsQuery;
use App\Application\ListKits\ListKits;
use App\Application\SaveKit\Data\KitWriting;
use App\Application\SaveKit\SaveKit;
use App\Application\Shared\KitBagInput;
use App\Application\Shared\KitGroupInput;
use App\Application\Shared\KitInput;
use App\Application\Shared\KitLineInput;
use App\Application\ShowKit\Data\KitQuery;
use App\Application\ShowKit\ShowKit;
use App\Application\Views\KitBagView;
use App\Application\Views\KitGroupView;
use App\Application\Views\KitLineView;
use App\Application\Views\KitView;
use App\Domain\Kit;
use App\Domain\KitSum;
use App\Domain\NotFound;
use App\Domain\Words;
use App\Infrastructure\InMemory\InMemoryInventory;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about the kits: writing one, adding to it, what it holds and what it weighs. */
final class KitsContext implements Context
{
    /** @var array<string, string> kit ids by name */
    private array $kits = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the owner saved the kit :name with:')]
    public function saved(string $name, TableNode $lines): void
    {
        $this->save($name, $lines);
        Assert::isInstanceOf($this->last->value, Kit::class);
    }

    #[When('the owner saves the kit :name with:')]
    public function save(string $name, TableNode $lines): void
    {
        $this->write(new KitInput($name, groups: $this->groups($lines)));
    }

    #[When('the owner saves the kit :name with the bags :bags and:')]
    public function saveWithBags(string $name, string $bags, TableNode $lines): void
    {
        $this->write(new KitInput($name, groups: $this->groups($lines), bags: array_map(
            static fn (string $b): KitBagInput => new KitBagInput(trim($b)),
            explode(';', $bags),
        )));
    }

    #[When('the owner saves the kit :name with the item :item as a bag and:')]
    public function saveWithItemAsBag(string $name, string $item, TableNode $lines): void
    {
        $bag = new KitBagInput($item, itemId: $this->last->item($item));
        $this->write(new KitInput($name, groups: $this->groups($lines), bags: [$bag]));
    }

    #[Given('the owner saved the kit :name with :count groups')]
    public function savedWithGroups(string $name, int $count): void
    {
        $this->write(new KitInput($name, groups: array_map(
            static fn (int $n): KitGroupInput => new KitGroupInput("Group $n"),
            range(1, $count),
        )));
    }

    #[When('the owner saves the kit :name with the variants :variants and:')]
    public function saveWithVariants(string $name, string $variants, TableNode $lines): void
    {
        $this->write(new KitInput($name, groups: $this->groups($lines), variants: explode(', ', $variants)));
    }

    #[When('the owner saves the kit :name of the item :item with:')]
    public function saveOfItem(string $name, string $item, TableNode $lines): void
    {
        $this->write(new KitInput(
            $name,
            describesItemId: $this->last->item($item),
            groups: $this->groups($lines),
        ));
    }

    #[When('the owner saves the kit :name from its version :version with:')]
    public function saveFrom(string $name, int $version, TableNode $lines): void
    {
        $this->write(new KitInput($name, groups: $this->groups($lines)), $this->id($name), $version);
    }

    #[When('the owner adds :item to the group :group of the kit :name')]
    public function add(string $item, string $group, string $name): void
    {
        $this->last->value = $this->pipelines->run(
            AddToKit::class,
            new KitAddition($this->id($name), $group, new KitLineInput($this->last->item($item))),
        );
    }

    #[When('the owner deletes the kit :name')]
    public function delete(string $name): void
    {
        $this->last->value = $this->pipelines->run(DeleteKit::class, new KitDeletion($this->id($name)));
    }

    #[Then('the kit :name weighs :sum')]
    public function weighs(string $name, string $sum): void
    {
        Assert::same(self::said($this->view($name)->sums, null), $sum);
    }

    #[Then('the kit :name weighs in :variant :sum')]
    public function weighsIn(string $name, string $variant, string $sum): void
    {
        Assert::same(self::said($this->view($name)->sums, $variant), $sum);
    }

    #[Then('the group :group of :name weighs :sum')]
    public function groupWeighs(string $group, string $name, string $sum): void
    {
        $found = array_find($this->view($name)->groups, static fn (KitGroupView $g): bool => $g->name === $group);
        Assert::notNull($found);
        Assert::same(self::said($found->sums, null), $sum);
    }

    #[Then('the bag :bag of :name weighs :sum')]
    public function bagWeighs(string $bag, string $name, string $sum): void
    {
        $found = array_find($this->view($name)->bags, static fn (KitBagView $b): bool => $b->bag->name === $bag);
        Assert::notNull($found);
        Assert::same(self::said($found->sums, null), $sum);
    }

    #[Then('the groups of :name are :groups')]
    public function groupsAre(string $name, string $groups): void
    {
        Assert::same(
            implode(', ', array_map(static fn (KitGroupView $g): string => $g->name, $this->view($name)->groups)),
            $groups,
        );
    }

    #[Then('the kit :name lists :things')]
    public function lists(string $name, string $things): void
    {
        $lines = array_merge(...array_map(
            static fn (KitGroupView $g): array => $g->lines,
            $this->view($name)->groups,
        ));
        Assert::same(implode(', ', array_map(
            static fn (KitLineView $l): string => ($l->item?->item->facts->name->asString() ?? $l->line->name)
                . ($l->isTaken ? '' : ' (not taken)'),
            $lines,
        )), $things);
    }

    #[Then(':item is in the kits :kits')]
    public function isIn(string $item, string $kits): void
    {
        $list = $this->pipelines->run(ListKits::class, new KitsQuery($this->last->item($item)));
        Assert::isInstanceOf($list, KitList::class);
        Assert::same(
            implode(', ', array_map(static fn (KitView $v): string => $v->kit->content->name, $list->kits)),
            $kits,
        );
    }

    #[Then('there is no kit :name')]
    public function noKit(string $name): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(ShowKit::class, new KitQuery($this->id($name))),
            NotFound::class,
        );
    }

    #[Then(':type was announced for the kit :name')]
    public function announced(string $type, string $name): void
    {
        Assert::inArray("$type {$this->id($name)}", $this->inventory->announced);
    }

    #[Then('the search document of the kit :name says :words')]
    public function documentSays(string $name, string $words): void
    {
        Assert::contains($this->inventory->documentWords($this->id($name)), Words::fold($words));
    }

    #[Then('the search document of the kit :name is gone')]
    public function documentGone(string $name): void
    {
        Assert::keyExists($this->inventory->searchDocuments, $this->id($name));
        Assert::null($this->inventory->searchDocuments[$this->id($name)]);
    }

    private function id(string $name): string
    {
        Assert::keyExists($this->kits, $name, "No kit $name in this scenario");

        return $this->kits[$name];
    }

    private function view(string $name): KitView
    {
        $view = $this->pipelines->run(ShowKit::class, new KitQuery($this->id($name)));
        Assert::isInstanceOf($view, KitView::class);

        return $view;
    }

    private function write(KitInput $input, ?string $id = null, ?int $version = null): void
    {
        $this->last->value = $this->pipelines->run(SaveKit::class, new KitWriting($input, $id, $version));
        if ($this->last->value instanceof Kit) {
            $this->kits[$input->name] = $this->last->value->id;
        }
    }

    /** @return list<KitGroupInput> the rows of the table, each with its group's name */
    private function groups(TableNode $table): array
    {
        $groups = [];
        foreach ($table->getColumnsHash() as $row) {
            $text = static fn (string $field): ?string => ($row[$field] ?? '') === '' ? null : $row[$field];
            $item = $text('item');
            $groups[$row['group'] ?? ''][] = new KitLineInput(
                // `?` is an item that is not there
                match ($item) {
                    null => null,
                    '?' => '01a27107-0000-7000-8000-0000000000ff',
                    default => $this->last->item($item),
                },
                $text('name'),
                weight: Rows::weight($text('weight')),
                quantity: (int) ($text('quantity') ?? 1),
                bag: $text('bag'),
                part: $text('part'),
                variant: $text('variant'),
                isWorn: $text('worn') === 'yes',
                isPrivate: $text('private') === 'yes',
            );
        }

        return array_map(
            static fn (string $name, array $lines): KitGroupInput => new KitGroupInput($name, $lines),
            array_keys($groups),
            array_values($groups),
        );
    }

    /**
     * A sum as the scenarios write it: `1179 g carried, 820 g worn, 1 + 1 not weighed`.
     *
     * @param list<KitSum> $sums
     */
    private static function said(array $sums, ?string $variant): string
    {
        $sum = array_find($sums, static fn (KitSum $s): bool => $s->variant === $variant);
        Assert::notNull($sum);
        $missing = $sum->carriedNotWeighed + $sum->wornNotWeighed;

        return "$sum->carriedGrams g carried, $sum->wornGrams g worn"
            . ($missing === 0 ? '' : ", $sum->carriedNotWeighed + $sum->wornNotWeighed not weighed");
    }
}
