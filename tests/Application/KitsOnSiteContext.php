<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ForgetSitePictures\Data\FileChanged;
use App\Application\ForgetSitePictures\Data\PicturesForgotten;
use App\Application\ForgetSitePictures\ForgetSitePictures;
use App\Application\ListPublicKits\Data\PublicKitList;
use App\Application\ListPublicKits\Data\PublicKitsQuery;
use App\Application\ListPublicKits\ListPublicKits;
use App\Application\MakeSitePictures\Data\PictureRound;
use App\Application\MakeSitePictures\Data\PicturesMade;
use App\Application\MakeSitePictures\MakeSitePictures;
use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Application\OpenPublicPicture\OpenPublicPicture;
use App\Application\ShowKit\Data\KitQuery;
use App\Application\ShowKit\ShowKit;
use App\Application\ShowKitOnSite\Data\KitToShow;
use App\Application\ShowKitOnSite\ShowKitOnSite;
use App\Application\ShowPublicKit\Data\PublicKitQuery;
use App\Application\ShowPublicKit\ShowPublicKit;
use App\Application\TakeKitOffSite\Data\KitToHide;
use App\Application\TakeKitOffSite\TakeKitOffSite;
use App\Application\Views\ItemView;
use App\Application\Views\KitView;
use App\Domain\Entry;
use App\Domain\Kit;
use App\Domain\Kits;
use App\Domain\NotFound;
use App\Domain\PublicKit;
use App\Domain\Site;
use App\Infrastructure\InMemory\InMemoryInventory;
use App\Tests\Support\Found;
use App\Tests\Support\GivenFiles;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about the kits on the owner's site: putting one there, taking it off, and what visitors read and see. */
final class KitsOnSiteContext implements Context
{
    /** the name of the last picture seen */
    private string $picture = '';

    private ?PicturesMade $made = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryInventory $inventory,
        private readonly Kits $kits,
        private readonly Site $site,
        private readonly GivenFiles $files,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the owner put the kit :name on the site')]
    public function wasPut(string $name): void
    {
        $this->put($name);
        Assert::isInstanceOf($this->last->value, Kit::class);
    }

    #[Given('the owner put the kit :name on the site at :slug')]
    public function wasPutAt(string $name, string $slug): void
    {
        $this->put($name, $slug);
        Assert::isInstanceOf($this->last->value, Kit::class);
    }

    #[When('the owner puts the kit :name on the site')]
    #[When('the owner puts the kit :name on the site at :slug')]
    public function put(string $name, ?string $slug = null): void
    {
        $this->last->value = $this->pipelines->run(ShowKitOnSite::class, new KitToShow($this->kit($name)->id, $slug));
    }

    #[When('the owner takes the kit :name off the site')]
    public function takeOff(string $name): void
    {
        $this->last->value = $this->pipelines->run(TakeKitOffSite::class, new KitToHide($this->kit($name)->id));
        Assert::isInstanceOf($this->last->value, Kit::class);
    }

    #[Given('the file of :item cannot be read')]
    public function cannotBeRead(string $item): void
    {
        $this->files->files[$this->photoOf($item)] = 'no picture';
    }

    #[When('the file of :item is replaced by :name')]
    public function isReplaced(string $item, string $name): void
    {
        $fileId = $this->photoOf($item);
        $this->files->files[$fileId] = $name;
        Assert::isInstanceOf(
            $this->pipelines->run(ForgetSitePictures::class, new FileChanged($fileId)),
            PicturesForgotten::class,
        );
    }

    #[When('the missing pictures are made')]
    public function makePictures(): void
    {
        foreach ($this->last->items as $id) {
            foreach ($this->inventory->entriesOf([$id])[$id] ?? [] as $entry) {
                $this->files->files[$entry->file->fileId ?? ''] ??= $entry->file->name ?? '';
            }
        }
        $made = $this->pipelines->run(MakeSitePictures::class, new PictureRound());
        Assert::isInstanceOf($made, PicturesMade::class);
        $this->made = $made;
    }

    #[Then(':count pictures were made, and :unreadable could not be')]
    public function pictures(int $count, int $unreadable): void
    {
        Assert::same([$this->made?->count, count($this->made->unreadable ?? [])], [$count, $unreadable]);
    }

    #[Then('the kit :name is on the site at :url')]
    public function isOnTheSite(string $name, string $url): void
    {
        $page = $this->view($name)->site;
        Assert::notNull($page);
        Assert::true($page->isShown);
        Assert::same($this->site->kitAt($page->slug), $url);
    }

    #[Then('the kit :name is on the site, but not shown')]
    public function isNotShown(string $name): void
    {
        Assert::false($this->view($name)->site?->isShown);
    }

    #[Then('the kit :name is not on the site')]
    public function isNotOnTheSite(string $name): void
    {
        Assert::null($this->view($name)->site);
    }

    #[Then('visitors can see in the kit :name what is private elsewhere: :things')]
    public function showsWhatIsPrivate(string $name, string $things): void
    {
        Assert::same(implode(', ', array_map(
            static fn (ItemView $item): string => $item->item->facts->name->asString(),
            $this->view($name)->privateElsewhere,
        )), $things);
    }

    #[Then('visitors see no kits')]
    public function seeNone(): void
    {
        $this->see('');
    }

    #[Then('visitors see the kits :names')]
    public function see(string $names): void
    {
        $list = $this->pipelines->run(ListPublicKits::class, new PublicKitsQuery());
        Assert::isInstanceOf($list, PublicKitList::class);
        Assert::same(implode(', ', array_map(
            static fn (PublicKit $kit): string => Found::text($kit->content, 'name'),
            $list->kits,
        )), $names);
    }

    #[Then('visitors find :name at :slug')]
    public function find(string $name, string $slug): void
    {
        Assert::same($this->at($slug)['name'] ?? null, $name);
    }

    #[Then('there is nothing for visitors at :slug')]
    public function findNothing(string $slug): void
    {
        Assert::isInstanceOf($this->pipelines->run(ShowPublicKit::class, new PublicKitQuery($slug)), NotFound::class);
    }

    #[Then('visitors read at :slug the things :things')]
    public function readThings(string $slug, string $things): void
    {
        Assert::same(implode('; ', array_map(
            static fn (mixed $group): string => Found::text($group, 'name') . ': '
                . implode(', ', Found::texts(Found::at($group, 'lines'), 'name')),
            Found::list($this->at($slug), 'groups'),
        )), $things);
    }

    #[Then('visitors read at :slug that it weighs :sum')]
    public function readWeight(string $slug, string $sum): void
    {
        $sums = Found::list($this->at($slug), 'sums');
        Assert::count($sums, 1);
        $number = static function (string $field) use ($sums): int {
            $number = Found::at($sums, 0, $field);
            Assert::integer($number);

            return $number;
        };
        [$carried, $worn] = [$number('carriedNotWeighed'), $number('wornNotWeighed')];
        Assert::same("{$number('carriedGrams')} g carried, {$number('wornGrams')} g worn"
            . ($carried + $worn === 0 ? '' : ", $carried + $worn not weighed"), $sum);
    }

    #[Then('visitors read at :slug that it is taken along for :kits')]
    public function readPackedIn(string $slug, string $kits): void
    {
        $packedIn = Found::at($this->at($slug), 'describes', 'packedIn');
        Assert::same(implode(', ', Found::texts($packedIn, 'name')), $kits);
    }

    #[Then(':thing has no picture at :slug')]
    public function hasNoPicture(string $thing, string $slug): void
    {
        Assert::null($this->pictureOf($thing, $slug));
    }

    #[Then('the picture of :thing at :slug is made of :file')]
    public function hasPicture(string $thing, string $slug, string $file): void
    {
        $this->picture = Found::text($this->pictureOf($thing, $slug), 'name');
        foreach (['small', 'large'] as $size) {
            $opened = $this->open($size);
            Assert::isInstanceOf($opened, OpenedPicture::class);
            Assert::same($opened->bytes, "$size $file");
        }
    }

    #[Then('that picture is gone')]
    public function pictureIsGone(): void
    {
        Assert::isInstanceOf($this->open('small'), NotFound::class);
        Assert::isInstanceOf($this->open('large'), NotFound::class);
    }

    #[Then('there are :count photos at :slug')]
    public function photos(int $count, string $slug): void
    {
        Assert::count(Found::list($this->at($slug), 'photos'), $count);
    }

    private function open(string $size): mixed
    {
        return $this->pipelines->run(OpenPublicPicture::class, new PublicPictureQuery($this->picture, $size));
    }

    private function pictureOf(string $thing, string $slug): mixed
    {
        foreach (Found::list($this->at($slug), 'groups') as $group) {
            foreach (Found::list($group, 'lines') as $line) {
                if (Found::at($line, 'name') === $thing) {
                    return Found::at($line, 'picture');
                }
            }
        }
        throw new LogicException("Visitors see no $thing");
    }

    /** @return array<array-key, mixed> */
    private function at(string $slug): array
    {
        $kit = $this->pipelines->run(ShowPublicKit::class, new PublicKitQuery($slug));
        Assert::isInstanceOf($kit, PublicKit::class);

        return $kit->content;
    }

    private function photoOf(string $item): string
    {
        $id = $this->last->item($item);
        $photo = array_find(
            $this->inventory->entriesOf([$id])[$id] ?? [],
            static fn (Entry $entry): bool => $entry->isPhoto(),
        );
        Assert::notNull($photo?->file);

        return $photo->file->fileId;
    }

    private function view(string $name): KitView
    {
        $view = $this->pipelines->run(ShowKit::class, new KitQuery($this->kit($name)->id));
        Assert::isInstanceOf($view, KitView::class);

        return $view;
    }

    private function kit(string $name): Kit
    {
        $kit = array_find($this->kits->kits(), static fn (Kit $kit): bool => $kit->content->name === $name);
        Assert::notNull($kit, "No kit $name in this scenario");

        return $kit;
    }
}
