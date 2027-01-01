<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SaveKit\Data\KitWriting;
use App\Application\SaveKit\SaveKit;
use App\Application\SetKitPhotos\Data\KitPhotosChange;
use App\Application\SetKitPhotos\SetKitPhotos;
use App\Application\Shared\KitBagInput;
use App\Application\Shared\KitInput;
use App\Application\Shared\KitPhotoInput;
use App\Domain\Kit;
use App\Domain\KitOutline;
use App\Domain\KitPhoto;
use App\Domain\Kits;
use App\Tests\Support\GivenFiles;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about the photos of a kit, and the outlines of the bags on them. */
final class KitPhotosContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Kits $kits,
        private readonly GivenFiles $files,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the owner gave the kit :name these photos:')]
    public function gave(string $name, TableNode $photos): void
    {
        $this->give($name, $photos);
        Assert::isInstanceOf($this->last->value, Kit::class);
    }

    #[When('the owner gives the kit :name these photos:')]
    public function give(string $name, TableNode $photos): void
    {
        $kit = $this->kit($name);
        $this->set($kit->id, $kit->version, array_map($this->photo(...), $photos->getColumnsHash()));
    }

    #[When('the owner gives the kit :name no photos')]
    public function giveNone(string $name): void
    {
        $kit = $this->kit($name);
        $this->set($kit->id, $kit->version, []);
    }

    #[When('the owner gives version :version of the kit :name the photo :file')]
    public function giveTo(int $version, string $name, string $file): void
    {
        $this->set($this->kit($name)->id, $version, [$this->photo(['file' => $file])]);
    }

    #[When('the owner saves :name again with the bags :bags')]
    public function saveAgain(string $name, string $bags): void
    {
        $kit = $this->kit($name);
        $this->last->value = $this->pipelines->run(SaveKit::class, new KitWriting(
            new KitInput($name, bags: array_map(
                static fn (string $bag): KitBagInput => new KitBagInput($bag),
                explode(', ', $bags),
            )),
            $kit->id,
            $kit->version,
        ));
    }

    #[Then('the photos of :name are :photos')]
    public function photosAre(string $name, string $photos): void
    {
        Assert::same(implode(', ', array_map(static function (KitPhoto $photo): string {
            $bags = implode(', ', array_map(static fn (KitOutline $o): string => $o->bag, $photo->outlines));

            return $photo->file->name . ($bags === '' ? '' : " ($bags)");
        }, $this->kit($name)->content->photos)), $photos);
    }

    /** @param list<KitPhotoInput> $photos */
    private function set(string $kitId, int $version, array $photos): void
    {
        $this->last->value = $this->pipelines->run(SetKitPhotos::class, new KitPhotosChange($kitId, $version, $photos));
    }

    /** @param array<string, string> $row */
    private function photo(array $row): KitPhotoInput
    {
        $given = static fn (string $field, string $else): string => ($row[$field] ?? '') === '' ? $else : $row[$field];
        $file = $given('file', '');
        $this->files->files["id of $file"] = $file;
        $outlines = [];
        foreach (explode('; ', $given('outlines', '')) as $outline) {
            $parts = explode(': ', $outline);
            if (isset($parts[1])) {
                $outlines[] = [$parts[0], $parts[1]];
            }
        }

        return new KitPhotoInput(
            "id of $file",
            $given('folder', 'inventory/kits') . "/$file",
            $file,
            'image/jpeg',
            120400,
            $given('title', ''),
            (int) $given('width', '800'),
            600,
            $outlines,
        );
    }

    private function kit(string $name): Kit
    {
        $kit = array_find($this->kits->kits(), static fn (Kit $kit): bool => $kit->content->name === $name);
        Assert::notNull($kit, "No kit $name in this scenario");

        return $kit;
    }
}
