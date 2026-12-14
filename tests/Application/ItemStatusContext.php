<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\MarkItemGone\Data\Going;
use App\Application\MarkItemGone\MarkItemGone;
use App\Application\MarkItemInUse\Data\BackInUse;
use App\Application\MarkItemInUse\MarkItemInUse;
use App\Domain\Item;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about items gone and in use again. */
final class ItemStatusContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[Given('the owner marked :name as :status')]
    public function marked(string $name, string $status): void
    {
        $this->markGone($name, $status);
        Assert::isInstanceOf($this->last->value, Item::class);
    }

    #[When('the owner marks :name as :status')]
    public function markGone(string $name, string $status): void
    {
        $this->last->value = $this->pipelines->run(MarkItemGone::class, new Going($this->last->item($name), $status));
    }

    #[When('the owner marks :name as :status on :day for :amount')]
    public function markGoneFor(string $name, string $status, string $day, string $amount): void
    {
        $this->last->value = $this->pipelines->run(
            MarkItemGone::class,
            new Going($this->last->item($name), $status, $day, Rows::money($amount)),
        );
    }

    #[When('the owner marks :name in use again')]
    public function markInUse(string $name): void
    {
        $this->last->value = $this->pipelines->run(MarkItemInUse::class, new BackInUse($this->last->item($name)));
    }
}
