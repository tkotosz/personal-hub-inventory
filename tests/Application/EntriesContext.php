<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddItemEntry\AddItemEntry;
use App\Application\AddItemEntry\Data\AddedEntry;
use App\Application\AddItemEntry\Data\NewEntry;
use App\Application\RemoveItemEntry\Data\EntryRemoval;
use App\Application\RemoveItemEntry\RemoveItemEntry;
use App\Application\ShowItem\Data\ItemQuery;
use App\Application\ShowItem\ShowItem;
use App\Application\Views\ItemView;
use App\Domain\Entry;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about an item's timeline: notes, links and files. */
final class EntriesContext implements Context
{
    /** @var array<string, string> the notes added, by text */
    private array $notes = [];

    private int $files = 0;

    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[Given('the owner added the note :text to :name')]
    public function added(string $text, string $name): void
    {
        $this->addNote($text, $name);
        Assert::isInstanceOf($this->last->value, AddedEntry::class);
    }

    #[When('the owner adds the note :text to :name')]
    public function addNote(string $text, string $name): void
    {
        $this->add(new NewEntry($this->last->item($name), 'NOTE', text: $text));
        if ($this->last->value instanceof AddedEntry) {
            $this->notes[$text] = $this->last->value->entry->id;
        }
    }

    #[When('the owner adds the link :url titled :title to :name')]
    public function addLink(string $url, string $title, string $name): void
    {
        $this->add(new NewEntry($this->last->item($name), 'LINK', url: $url, title: $title));
    }

    #[Given('the owner added the link :url titled :title to :name')]
    public function addedLink(string $url, string $title, string $name): void
    {
        $this->addLink($url, $title, $name);
        Assert::isInstanceOf($this->last->value, AddedEntry::class);
    }

    #[When('the owner removes the link :url of :name')]
    public function removeLink(string $url, string $name): void
    {
        foreach ($this->view($name)->entries as $entry) {
            if ($entry->url === $url) {
                $this->last->value = $this->pipelines->run(RemoveItemEntry::class, new EntryRemoval($entry->id));
            }
        }
    }

    #[When('the owner adds the file :path as :role to :name')]
    public function addFile(string $path, string $role, string $name): void
    {
        $this->add(new NewEntry(
            $this->last->item($name),
            'FILE',
            fileId: '01a27107-0000-7000-8000-00000000f00' . ++$this->files,
            path: $path,
            name: basename($path),
            mediaType: 'image/jpeg',
            size: 120400,
            role: $role,
        ));
    }

    #[When('the owner removes the note :text')]
    public function removeNote(string $text): void
    {
        Assert::keyExists($this->notes, $text);
        $this->last->value = $this->pipelines->run(RemoveItemEntry::class, new EntryRemoval($this->notes[$text]));
    }

    #[Then('the timeline of :name shows :kinds')]
    public function timeline(string $name, string $kinds): void
    {
        Assert::same(
            implode(', ', array_map(static fn (Entry $e): string => $e->kind->value, $this->view($name)->entries)),
            $kinds,
        );
    }

    #[Then('the picture of :name is :file')]
    public function picture(string $name, string $file): void
    {
        Assert::same($this->view($name)->picture?->file?->name, $file);
    }

    private function add(NewEntry $entry): void
    {
        $this->last->value = $this->pipelines->run(AddItemEntry::class, $entry);
    }

    private function view(string $name): ItemView
    {
        $view = $this->pipelines->run(ShowItem::class, new ItemQuery($this->last->item($name)));
        Assert::isInstanceOf($view, ItemView::class);

        return $view;
    }
}
