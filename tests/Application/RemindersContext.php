<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SendReminders\Data\ReminderRound;
use App\Application\SendReminders\Data\RemindersSent;
use App\Application\SendReminders\SendReminders;
use App\Application\ShowItem\Data\ItemQuery;
use App\Application\ShowItem\ShowItem;
use App\Application\Views\ItemView;
use App\Domain\Notification;
use App\Infrastructure\InMemory\InMemoryInventory;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use DateTimeZone;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about the reminders the worker sends through the notifier. */
final class RemindersContext implements Context
{
    /** how many notifications were there before the last round */
    private int $before = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the reminders due were sent')]
    public function wereSent(): void
    {
        $this->send();
    }

    #[When('the reminders due are sent')]
    public function send(): void
    {
        $this->before = count($this->inventory->notifications);
        $sent = $this->pipelines->run(SendReminders::class, new ReminderRound());
        Assert::isInstanceOf($sent, RemindersSent::class);
    }

    #[Then('the owner is reminded :title')]
    public function reminded(string $title): void
    {
        Assert::same(array_map(static fn (Notification $n): string => $n->title, $this->sent()), [$title]);
    }

    #[Then('the reminder\'s link is the page of :name')]
    public function linkIs(string $name): void
    {
        $sent = $this->sent();
        Assert::count($sent, 1);
        Assert::same($sent[0]->link, "/inventory/{$this->last->item($name)}");
    }

    #[Then('no more reminders are sent')]
    #[Then('no reminder is sent')]
    public function noneSent(): void
    {
        Assert::same($this->sent(), []);
    }

    #[Then('the next reminder of :name is at :moment')]
    public function nextAt(string $name, string $moment): void
    {
        $view = $this->pipelines->run(ShowItem::class, new ItemQuery($this->last->item($name)));
        Assert::isInstanceOf($view, ItemView::class);
        Assert::same(
            $view->nextReminderAt?->setTimezone(new DateTimeZone('Europe/Budapest'))->format('Y-m-d H:i'),
            $moment,
        );
    }

    /** @return list<Notification> the notifications of the last round */
    private function sent(): array
    {
        return array_slice($this->inventory->notifications, $this->before);
    }
}
