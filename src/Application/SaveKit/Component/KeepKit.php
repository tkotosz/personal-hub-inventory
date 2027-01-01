<?php

declare(strict_types=1);

namespace App\Application\SaveKit\Component;

use App\Application\SaveKit\Data\KitWriting;
use App\Application\Shared\KitChanged;
use App\Application\Shared\KitFields;
use App\Application\Shared\OwnerClock;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Kit;
use App\Domain\Kits;
use App\Domain\NotAllowed;
use App\Domain\NotFound;

/**
 * The kit read, then kept (`created` or `updated`); one that was changed since it was read is not
 * overwritten. The store can be down: that throws.
 */
final readonly class KeepKit
{
    public function __construct(
        private Kits $kits,
        private KitFields $fields,
        private Ids $ids,
        private OwnerClock $clock,
    ) {
    }

    public function __invoke(KitWriting $writing): Kit|InvalidInput|NotFound|NotAllowed
    {
        $before = null;
        if ($writing->id !== null) {
            $before = $this->kits->kit($writing->id);
            if ($before === null) {
                return new NotFound($writing->id, 'No such kit');
            }
            if ($before->version !== $writing->version) {
                return KitChanged::error();
            }
        }
        $content = $this->fields->read($writing->kit, $before->content->photos ?? []);
        if ($content instanceof InvalidInput) {
            return $content;
        }
        if ($before === null) {
            $kit = Kit::start($this->ids->next(), $content, $this->clock->now());
            $this->kits->add($kit);

            return $kit;
        }
        $kit = $before->changed($content, $this->clock->now());

        return $this->kits->save($kit) ? $kit : KitChanged::error();
    }
}
