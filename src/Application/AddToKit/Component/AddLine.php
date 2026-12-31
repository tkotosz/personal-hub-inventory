<?php

declare(strict_types=1);

namespace App\Application\AddToKit\Component;

use App\Application\AddToKit\Data\KitAddition;
use App\Application\Shared\KitChanged;
use App\Application\Shared\KitFields;
use App\Application\Shared\OwnerClock;
use App\Domain\InvalidInput;
use App\Domain\Kit;
use App\Domain\KitName;
use App\Domain\Kits;
use App\Domain\NotAllowed;
use App\Domain\NotFound;

/** The thing read and put at the end of its group, the kit kept (`updated`). The store can be down: that throws. */
final readonly class AddLine
{
    public function __construct(private Kits $kits, private KitFields $fields, private OwnerClock $clock)
    {
    }

    public function __invoke(KitAddition $addition): Kit|InvalidInput|NotFound|NotAllowed
    {
        $kit = $this->kits->kit($addition->kitId);
        if ($kit === null) {
            return new NotFound($addition->kitId, 'No such kit');
        }
        $group = KitName::from($addition->group, ['input', 'group']);
        if ($group instanceof InvalidInput) {
            return $group;
        }
        $line = $this->fields->line($addition->line, ['input', 'line']);
        if ($line instanceof InvalidInput) {
            return $line;
        }
        $content = $kit->content->with($group, $line);
        if ($content instanceof InvalidInput) {
            // the rest of the kit was right before: what is wrong is about this line, or one group too many
            $field = $content->path[count($content->path) - 1] ?? '';

            return new InvalidInput(
                $content->code,
                $field === 'groups' ? ['input', 'group'] : ['input', 'line', $field],
                $content->message,
            );
        }
        $changed = $kit->changed($content, $this->clock->now());

        return $this->kits->save($changed) ? $changed : KitChanged::error();
    }
}
