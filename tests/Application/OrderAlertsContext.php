<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SendOrderAlerts\Data\AlertRound;
use App\Application\SendOrderAlerts\Data\AlertsSent;
use App\Application\SendOrderAlerts\SendOrderAlerts;
use App\Domain\Notification;
use App\Infrastructure\InMemory\InMemoryInventory;
use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeStepScope;
use Behat\Hook\BeforeStep;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about what the owner is told of the orders. */
final class OrderAlertsContext implements Context
{
    /** how many notifications were there before the last round */
    private int $before = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
    ) {
    }

    #[When('the order alerts are sent')]
    public function send(): void
    {
        $this->before();
        $sent = $this->pipelines->run(SendOrderAlerts::class, new AlertRound());
        Assert::isInstanceOf($sent, AlertsSent::class);
        Assert::count($this->told(), $sent->count);
    }

    /** Reading the mails can tell something as well: what follows is about this round. */
    #[BeforeStep]
    public function before(?BeforeStepScope $scope = null): void
    {
        if ($scope === null || $scope->getStep()->getText() === 'the mails are read') {
            $this->before = count($this->inventory->notifications);
        }
    }

    #[Then('the owner is told :title')]
    public function isTold(string $title): void
    {
        Assert::same(array_map(static fn (Notification $n): string => $n->title, $this->told()), [$title]);
    }

    #[Then('a tap on it opens :link')]
    public function opens(string $link): void
    {
        Assert::same(array_map(static fn (Notification $n): string => $n->link, $this->told()), [$link]);
    }

    #[Then('the alert says :text')]
    public function says(string $text): void
    {
        Assert::same(array_map(static fn (Notification $n): ?string => $n->text, $this->told()), [$text]);
    }

    #[Then('nothing is told')]
    public function nothing(): void
    {
        Assert::same($this->told(), []);
    }

    /** @return list<Notification> */
    private function told(): array
    {
        return array_slice($this->inventory->notifications, $this->before);
    }
}
