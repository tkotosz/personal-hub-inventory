<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\MergeOrders\Data\Merging;
use App\Application\MergeOrders\MergeOrders;
use App\Application\ReadOrderMails\Data\MailsRead;
use App\Application\ReadOrderMails\Data\ReadingRound;
use App\Application\ReadOrderMails\ReadOrderMails;
use App\Application\ReceiveOrderMail\Data\GivenMail;
use App\Application\ReceiveOrderMail\Data\MailTaken;
use App\Application\ReceiveOrderMail\ReceiveOrderMail;
use App\Domain\Day;
use App\Domain\OrderMailFacts;
use App\Domain\OrderMailKind;
use App\Domain\ReadingFailed;
use App\Domain\ReadingNeeds;
use App\Infrastructure\InMemory\InMemoryInventory;
use App\Infrastructure\InMemory\InMemoryOrders;
use App\Tests\Support\ToldMailReader;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use DateTimeZone;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * Steps about the mails: given to be read, what the reader says of them (`products`: names and
 * prices, `;` between them, `*` after one that gets used up), and the strays merged.
 */
final class OrderMailsContext implements Context
{
    private int $mails = 0;

    private ?MailsRead $read = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
        private readonly InMemoryOrders $orders,
        private readonly ToldMailReader $reader,
        private readonly LastOrder $order,
        private readonly LastResult $last,
    ) {
    }

    #[When('a mail :subject comes from :sender')]
    #[Given('a mail :subject came from :sender')]
    public function mail(string $subject, string $sender): void
    {
        $this->comes($subject, $sender, '2026-12-14 08:00');
    }

    #[When('the mail is given again')]
    public function again(): void
    {
        $this->give('Your order BS-1001', 'Bike Shop', '2026-12-14 08:00');
    }

    #[Given('a mail from :shop on :moment says:')]
    public function says(string $shop, string $moment, TableNode $says): void
    {
        $this->comes('Your order', $shop, $moment);
        $row = InventoryContext::fields($says);
        $kind = OrderMailKind::tryFrom($row['kind'] ?? '');
        if ($kind !== null) {
            $this->reader->says["mail-{$this->mails}"] = new OrderMailFacts(
                $kind,
                $shop,
                $row['number'] ?? '',
                $row['courier'] ?? '',
                str_replace(' ', '', $row['parcel'] ?? ''),
                Day::from($row['expected'] ?? ''),
                $row['place'] ?? '',
                $row['code'] ?? '',
                Day::from($row['lastDay'] ?? ''),
                OrderRows::money($row['total'] ?? ''),
                OrderRows::lines($row['products'] ?? ''),
                $row['about'] ?? '',
            );
        }
    }

    #[Given('a mail from :shop on :moment that cannot be read')]
    public function unreadable(string $shop, string $moment): void
    {
        $this->comes('Your order', $shop, $moment);
        $this->reader->says["mail-{$this->mails}"] = new ReadingFailed('The answer stopped: refusal', false);
    }

    #[Given('the reader cannot be asked')]
    public function readerDown(): void
    {
        $this->reader->always = new ReadingFailed('Anthropic did not answer', true);
    }

    #[Given('the reader has no credit left')]
    public function noCredit(): void
    {
        $this->reader->always = new ReadingFailed('Anthropic answered billing_error', true, ReadingNeeds::Credit);
    }

    #[Given('the reader refuses the key')]
    public function noKey(): void
    {
        $this->reader->always = new ReadingFailed('Anthropic refused the key', true, ReadingNeeds::Key);
    }

    #[Given('the reader can be asked again')]
    public function readerBack(): void
    {
        $this->reader->always = null;
    }

    #[When('the mails are read')]
    #[Given('the mails were read')]
    public function read(): void
    {
        $read = $this->pipelines->run(ReadOrderMails::class, new ReadingRound());
        Assert::isInstanceOf($read, MailsRead::class, var_export($read, true));
        $this->read = $read;
    }

    #[When('the owner merges the stray into the order :number')]
    public function mergeStray(string $number): void
    {
        $this->merge($this->order->stray()->order->id, $number);
    }

    #[When('the owner merges the order :one into the order :other')]
    public function mergeOrder(string $one, string $other): void
    {
        $this->merge($this->order->numbered($one)->order->id, $other);
    }

    #[Then('the mail is ignored')]
    public function ignored(): void
    {
        Assert::same($this->last->value, MailTaken::Ignored);
    }

    #[Then('the mail is known already')]
    public function known(): void
    {
        Assert::same($this->last->value, MailTaken::Known);
    }

    #[Then('every mail is read')]
    public function noneWaits(): void
    {
        $this->waits(0);
    }

    #[Then(':count mail waits to be read')]
    public function waits(int $count): void
    {
        Assert::same($this->orders->mailsWaiting(), $count);
    }

    #[Then('the reading stopped')]
    public function stopped(): void
    {
        Assert::same($this->read?->stopped?->reason, 'Anthropic did not answer');
    }

    #[Then(':count mail is settled')]
    #[Then(':count mails are settled')]
    public function settled(int $count): void
    {
        $settled = array_filter(
            $this->inventory->announced,
            static fn (string $a): bool => str_starts_with($a, 'inventory.orderMail.settled '),
        );
        Assert::count($settled, $count);
        Assert::uniqueValues($settled);
    }

    /** A new mail, given to be read. */
    private function comes(string $subject, string $sender, string $moment): void
    {
        ++$this->mails;
        $this->give($subject, $sender, $moment);
    }

    private function give(string $subject, string $sender, string $moment): void
    {
        $at = new DateTimeImmutable($moment, new DateTimeZone('Europe/Budapest'));
        $this->last->value = $this->pipelines->run(ReceiveOrderMail::class, new GivenMail(
            "mail-{$this->mails}",
            $sender,
            'post@shop.example',
            $subject,
            'Hello!',
            [],
            $at->format(DATE_ATOM),
        ));
    }

    private function merge(string $id, string $number): void
    {
        $this->last->value = $this->pipelines->run(
            MergeOrders::class,
            new Merging($id, $this->order->numbered($number)->order->id),
        );
    }
}
