<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Views\ItemPage;
use LogicException;

/**
 * What the scenario has done so far: the value or domain error the last use case gave, the items
 * by name, the purchase "the purchase" means, the matters by title (each given an id), and the
 * last page of items read. Behat makes the container anew for each scenario, so each scenario
 * starts with a new one.
 */
final class LastResult
{
    /** the value or domain error the last use case gave; null before any use case ran */
    public mixed $value = null;

    /** @var array<string, string> item ids by name */
    public array $items = [];

    /** the id of the purchase "the purchase" means */
    public ?string $purchaseId = null;

    /** @var array<string, string> matter ids by title (made up: matters is not here) */
    public array $matters = [];

    public ?ItemPage $page = null;

    /** The id of the item of that name. */
    public function item(string $name): string
    {
        if (!isset($this->items[$name])) {
            throw new LogicException("No item \"$name\" in this scenario");
        }

        return $this->items[$name];
    }

    /** The id a matter of that title gets in this scenario (the same title, the same id). */
    public function matter(string $title): string
    {
        return $this->matters[$title] ??= sprintf('0193aaaa-0000-7000-8000-%012d', count($this->matters) + 1);
    }
}
