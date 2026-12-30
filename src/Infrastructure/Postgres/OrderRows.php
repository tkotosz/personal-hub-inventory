<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Currency;
use App\Domain\Day;
use App\Domain\Money;
use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\OrderMail;
use App\Domain\OrderMailKind;
use App\Domain\OrderStatus;
use App\Domain\Parcel;
use App\Domain\ParcelStatus;
use App\Domain\ReadingStop;
use App\Domain\WaitingMail;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;

/**
 * Orders and waiting mails to the tables' rows and back (as `InventoryRows`): times in UTC with
 * microseconds, days as `YYYY-MM-DD`, amounts as minor units and a currency, an order's lines,
 * parcels and mails as JSON. A row that holds no valid value throws.
 */
final readonly class OrderRows
{
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public const string ORDER_COLUMNS = 'id, shop, order_number, '
        . "to_char(ordered_on, 'YYYY-MM-DD') AS ordered_on, to_char(expected_on, 'YYYY-MM-DD') AS expected_on, "
        . 'total_minor, total_currency, lines, parcels, mails, notified, needs_look, '
        . "to_char(shipped_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS shipped_at, '
        . "to_char(marked_arrived_on, 'YYYY-MM-DD') AS marked_arrived_on, closed_as, "
        . "to_char(closed_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS closed_at, purchase_id, '
        . "to_char(created_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS created_at, '
        . "to_char(updated_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS updated_at';

    public const string MAIL_COLUMNS = 'id, mail, attempts, '
        . "to_char(received_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS received_at, '
        . "to_char(next_try_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS next_try_at';

    public const string STOP_COLUMNS = "to_char(since AT TIME ZONE 'UTC', " . self::TEXT . ') AS since, told';

    /** @return array<string, string|int|null> */
    public static function orderRow(Order $order): array
    {
        $created = $order->createdAt ?? $order->updatedAt ?? throw new RuntimeException('An order without its time');

        return [
            'id' => $order->id,
            'shop' => $order->shop,
            'order_number' => $order->orderNumber,
            'ordered_on' => $order->orderedOn->iso,
            'expected_on' => $order->expectedOn?->iso,
            'total_minor' => $order->total?->minor,
            'total_currency' => $order->total?->currency->code,
            'lines' => json_encode(array_map(self::lineData(...), $order->lines)),
            'parcels' => json_encode(array_map(self::parcelData(...), $order->parcels)),
            'mails' => json_encode(array_map(self::mailData(...), $order->mails)),
            'notified' => json_encode($order->notified),
            'needs_look' => $order->needsLook ? 'true' : 'false',
            'shipped_at' => self::timeOrNull($order->shippedAt),
            'marked_arrived_on' => $order->markedArrivedOn?->iso,
            'closed_as' => $order->closedAs?->value,
            'closed_at' => self::timeOrNull($order->closedAt),
            'purchase_id' => $order->purchaseId,
            'created_at' => InventoryRows::time($created),
            'updated_at' => InventoryRows::time($order->updatedAt ?? $created),
        ];
    }

    /** @param array<array-key, mixed> $row */
    public static function order(array $row): Order
    {
        $closedAs = self::text($row, 'closed_as');

        return new Order(
            self::needed(self::text($row, 'id'), 'id'),
            self::needed(self::text($row, 'shop'), 'shop'),
            self::text($row, 'order_number'),
            self::needed(self::day($row, 'ordered_on'), 'ordered_on'),
            self::day($row, 'expected_on'),
            self::money($row, 'total_minor', 'total_currency'),
            array_map(self::line(...), self::list($row, 'lines')),
            array_map(self::parcel(...), self::list($row, 'parcels')),
            array_map(self::mail(...), self::list($row, 'mails')),
            self::moment($row, 'shipped_at'),
            self::day($row, 'marked_arrived_on'),
            $closedAs === null ? null : OrderStatus::from($closedAs),
            self::moment($row, 'closed_at'),
            self::text($row, 'purchase_id'),
            ($row['needs_look'] ?? null) === true,
            self::texts(self::json($row, 'notified')),
            self::moment($row, 'created_at'),
            self::moment($row, 'updated_at'),
        );
    }

    /** What a waiting mail's row keeps until it is read. */
    public static function waitingData(WaitingMail $mail): string
    {
        return json_encode([
            'sender' => $mail->sender,
            'address' => $mail->address,
            'subject' => $mail->subject,
            'text' => $mail->text,
            'attachments' => $mail->attachments,
        ], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** @param array<array-key, mixed> $row */
    public static function waiting(array $row): WaitingMail
    {
        $mail = self::json($row, 'mail');

        return new WaitingMail(
            self::needed(self::text($row, 'id'), 'id'),
            self::text($mail, 'sender') ?? '',
            self::text($mail, 'address') ?? '',
            self::text($mail, 'subject') ?? '',
            self::text($mail, 'text') ?? '',
            self::texts(is_array($mail['attachments'] ?? null) ? $mail['attachments'] : []),
            self::needed(self::moment($row, 'received_at'), 'received_at'),
            self::number($row, 'attempts') ?? 0,
            self::needed(self::moment($row, 'next_try_at'), 'next_try_at'),
        );
    }

    /** @param array<array-key, mixed> $row */
    public static function stop(array $row): ReadingStop
    {
        return new ReadingStop(self::needed(self::moment($row, 'since'), 'since'), self::text($row, 'told'));
    }

    /** @return array<string, string|int|bool|null> */
    private static function lineData(OrderLine $line): array
    {
        return [
            'name' => $line->name,
            'quantity' => $line->quantity,
            'minor' => $line->price?->minor,
            'currency' => $line->price?->currency->code,
            'keeps' => $line->keeps,
            'category' => $line->category,
            'putAway' => $line->putAway,
        ];
    }

    /** @param array<array-key, mixed> $data */
    private static function line(array $data): OrderLine
    {
        return new OrderLine(
            self::text($data, 'name') ?? '',
            self::number($data, 'quantity') ?? 1,
            self::money($data, 'minor', 'currency'),
            ($data['keeps'] ?? null) === true,
            self::text($data, 'category'),
            ($data['putAway'] ?? null) === true,
        );
    }

    /** @return array<string, string|bool|null> */
    private static function parcelData(Parcel $parcel): array
    {
        return [
            'number' => $parcel->number,
            'courier' => $parcel->courier,
            'status' => $parcel->status->value,
            'expectedOn' => $parcel->expectedOn?->iso,
            'pickupPlace' => $parcel->pickupPlace,
            'pickupCode' => $parcel->pickupCode,
            'pickupLastDay' => $parcel->pickupLastDay?->iso,
            'confirmed' => $parcel->confirmed,
            'deliveredOn' => $parcel->deliveredOn?->iso,
            'toldAt' => self::time($parcel->toldAt),
        ];
    }

    /** @param array<array-key, mixed> $data */
    private static function parcel(array $data): Parcel
    {
        return new Parcel(
            self::text($data, 'number') ?? '',
            self::text($data, 'courier') ?? '',
            ParcelStatus::from(self::needed(self::text($data, 'status'), 'status')),
            self::day($data, 'expectedOn'),
            self::text($data, 'pickupPlace') ?? '',
            self::text($data, 'pickupCode') ?? '',
            self::day($data, 'pickupLastDay'),
            ($data['confirmed'] ?? null) === true,
            self::day($data, 'deliveredOn'),
            self::needed(self::moment($data, 'toldAt'), 'toldAt'),
        );
    }

    /** @return array<string, string|bool> */
    private static function mailData(OrderMail $mail): array
    {
        return [
            'id' => $mail->id,
            'subject' => $mail->subject,
            'sender' => $mail->sender,
            'kind' => $mail->kind->value,
            'receivedAt' => self::time($mail->receivedAt),
            'settled' => $mail->settled,
        ];
    }

    /** @param array<array-key, mixed> $data */
    private static function mail(array $data): OrderMail
    {
        return new OrderMail(
            self::needed(self::text($data, 'id'), 'id'),
            self::text($data, 'subject') ?? '',
            self::text($data, 'sender') ?? '',
            OrderMailKind::from(self::needed(self::text($data, 'kind'), 'kind')),
            self::needed(self::moment($data, 'receivedAt'), 'receivedAt'),
            ($data['settled'] ?? null) === true,
        );
    }

    /** As the JSON columns keep it, and as to_char() gives the others. */
    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(self::READ);
    }

    private static function timeOrNull(?DateTimeImmutable $time): ?string
    {
        return $time === null ? null : InventoryRows::time($time);
    }

    /** @param array<array-key, mixed> $data */
    private static function text(array $data, string $key): ?string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : null;
    }

    /** @param array<array-key, mixed> $data */
    private static function number(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_int($value) ? $value : (is_string($value) && is_numeric($value) ? (int) $value : null);
    }

    /** @param array<array-key, mixed> $data */
    private static function day(array $data, string $key): ?Day
    {
        return Day::from(self::text($data, $key) ?? '');
    }

    /** @param array<array-key, mixed> $data */
    private static function moment(array $data, string $key): ?DateTimeImmutable
    {
        $text = self::text($data, $key);
        if ($text === null) {
            return null;
        }
        $moment = DateTimeImmutable::createFromFormat(self::READ, $text, new DateTimeZone('UTC'));

        return $moment === false ? throw new RuntimeException("$key holds no time") : $moment;
    }

    /** @param array<array-key, mixed> $data */
    private static function money(array $data, string $minor, string $currency): ?Money
    {
        $amount = self::number($data, $minor);
        $code = Currency::from(self::text($data, $currency) ?? '');

        return $amount === null || !$code instanceof Currency ? null : Money::ofMinor($amount, $code);
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array<array-key, mixed>
     */
    private static function json(array $row, string $column): array
    {
        try {
            $data = json_decode(self::text($row, $column) ?? 'null', true);
        } catch (JsonException $exception) {
            throw new RuntimeException("$column holds no JSON", 0, $exception);
        }

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<array-key, mixed> $row
     * @return list<array<array-key, mixed>>
     */
    private static function list(array $row, string $column): array
    {
        return array_values(array_filter(self::json($row, $column), is_array(...)));
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<string>
     */
    private static function texts(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }

    /**
     * @template T
     * @param T|null $value
     * @return T
     */
    private static function needed(mixed $value, string $what): mixed
    {
        return $value ?? throw new RuntimeException("An order's $what is missing");
    }
}
