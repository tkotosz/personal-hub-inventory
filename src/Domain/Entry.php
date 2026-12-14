<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * One thing in an item's timeline: a note ("chain replaced at 3 000 km"), a link (the product
 * page, the manual online) or a file with its role (the receipt, a photo).
 */
final readonly class Entry
{
    public const int MAX_NOTE = 10000;
    public const int MAX_LINK_TITLE = 300;

    private function __construct(
        public string $id,
        public string $itemId,
        public EntryKind $kind,
        public DateTimeImmutable $createdAt,
        public ?string $text = null,
        public ?string $url = null,
        public ?string $title = null,
        public ?FileRef $file = null,
        public ?FileRole $role = null,
    ) {
    }

    /** A note: 1 to 10 000 characters, not only spaces. */
    public static function note(string $id, string $itemId, DateTimeImmutable $at, string $text): self|InvalidInput
    {
        $text = trim($text);

        return $text === '' || mb_strlen($text) > self::MAX_NOTE
            ? new InvalidInput('INVALID_ENTRY', ['input', 'text'], 'A note is 1 to 10000 characters, not only spaces.')
            : new self($id, $itemId, EntryKind::Note, $at, text: $text);
    }

    /** A link: an http or https address and a title (at most 300 characters; blank: none). */
    public static function link(
        string $id,
        string $itemId,
        DateTimeImmutable $at,
        string $url,
        ?string $title,
    ): self|InvalidInput {
        $url = WebAddress::from($url, ['input', 'url'], 'INVALID_ENTRY');
        if ($url instanceof InvalidInput) {
            return $url;
        }
        $title = trim($title ?? '');
        if (mb_strlen($title) > self::MAX_LINK_TITLE) {
            return new InvalidInput('INVALID_ENTRY', ['input', 'title'], "A link's title is at most 300 characters.");
        }

        return new self($id, $itemId, EntryKind::Link, $at, url: $url, title: $title === '' ? null : $title);
    }

    /** A file the files service keeps, with its role. */
    public static function file(string $id, string $itemId, DateTimeImmutable $at, FileRef $file, FileRole $role): self
    {
        return new self($id, $itemId, EntryKind::File, $at, file: $file, role: $role);
    }

    /** As kept (a store reading it back). */
    public static function restore(
        string $id,
        string $itemId,
        EntryKind $kind,
        DateTimeImmutable $createdAt,
        ?string $text,
        ?string $url,
        ?string $title,
        ?FileRef $file,
        ?FileRole $role,
    ): self {
        return new self($id, $itemId, $kind, $createdAt, $text, $url, $title, $file, $role);
    }

    public function isPhoto(): bool
    {
        return $this->kind === EntryKind::File && $this->role === FileRole::Photo;
    }

    /** The words search finds it by: a note's text, a link's title, a file's name. */
    public function words(): string
    {
        return match ($this->kind) {
            EntryKind::Note => (string) $this->text,
            EntryKind::Link => (string) $this->title,
            EntryKind::File => $this->file === null ? '' : $this->file->name,
        };
    }
}
