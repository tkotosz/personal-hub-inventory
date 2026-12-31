<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\InvalidInput;
use App\Domain\Inventory;
use App\Domain\KitBag;
use App\Domain\KitContent;
use App\Domain\KitFact;
use App\Domain\KitGroup;
use App\Domain\KitLine;
use App\Domain\KitName;
use App\Domain\Line;
use App\Domain\Text;
use RuntimeException;

/** A kit as given, read into its content; the items it points to have to be there (in the trash they are). */
final readonly class KitFields
{
    public function __construct(private Inventory $inventory)
    {
    }

    /** @throws RuntimeException the store is down */
    public function read(KitInput $input): KitContent|InvalidInput
    {
        $name = KitName::from($input->name, ['input', 'name']);
        if ($name instanceof InvalidInput) {
            return $name;
        }
        $text = Text::optional($input->text, ['input', 'text'], KitContent::MAX_TEXT);
        if ($text instanceof InvalidInput) {
            return $text;
        }
        $describes = $this->item($input->describesItemId, ['input', 'describesItemId']);
        if ($describes instanceof InvalidInput) {
            return $describes;
        }
        $facts = self::each($input->facts, ['input', 'facts'], self::fact(...));
        if ($facts instanceof InvalidInput) {
            return $facts;
        }
        $variants = self::each($input->variants, ['input', 'variants'], KitName::from(...));
        if ($variants instanceof InvalidInput) {
            return $variants;
        }
        $bags = self::each($input->bags, ['input', 'bags'], $this->bag(...));
        if ($bags instanceof InvalidInput) {
            return $bags;
        }
        $groups = self::each($input->groups, ['input', 'groups'], $this->group(...));
        if ($groups instanceof InvalidInput) {
            return $groups;
        }

        return KitContent::from($name, $text, $describes, $facts, $variants, $bags, $groups);
    }

    /**
     * @param list<string> $path the line's field
     * @throws RuntimeException the store is down
     */
    public function line(KitLineInput $input, array $path): KitLine|InvalidInput
    {
        $itemId = $this->item($input->itemId, [...$path, 'itemId']);
        if ($itemId instanceof InvalidInput) {
            return $itemId;
        }
        $texts = [];
        $given = [
            'brand' => $input->brand,
            'model' => $input->model,
            'bag' => $input->bag,
            'part' => $input->part,
            'variant' => $input->variant,
        ];
        foreach ($given as $field => $text) {
            $text = Line::optional($text, $field, KitName::MAX, $path);
            if ($text instanceof InvalidInput) {
                return $text;
            }
            $texts[$field] = $text;
        }
        $note = Text::optional($input->note, [...$path, 'note'], KitLine::MAX_NOTE);
        if ($note instanceof InvalidInput) {
            return $note;
        }
        $weight = ItemFields::weight($input->weight, [...$path, 'weight']);
        if ($weight instanceof InvalidInput) {
            return $weight;
        }
        if ($input->quantity < 1 || $input->quantity > KitLine::MAX_QUANTITY) {
            return new InvalidInput(
                'INVALID_QUANTITY',
                [...$path, 'quantity'],
                'A quantity is a whole number from 1 to 1000.',
            );
        }
        $name = null;
        if ($itemId === null) {
            $name = KitName::from($input->name ?? '', [...$path, 'name']);
            if ($name instanceof InvalidInput) {
                return $name;
            }
        } elseif ($weight !== null && $texts['part'] === null) {
            return new InvalidInput(
                'INVALID_WEIGHT',
                [...$path, 'weight'],
                'An item has its own weight; only a part of it is given one here.',
            );
        }

        return new KitLine(
            $itemId,
            $name,
            // an item's words are its own
            $itemId === null ? $texts['brand'] : null,
            $itemId === null ? $texts['model'] : null,
            $weight,
            $input->quantity,
            $texts['bag'],
            $itemId === null ? null : $texts['part'],
            $texts['variant'],
            $input->isWorn,
            $input->isPrivate,
            $note,
        );
    }

    /**
     * @param list<string> $path the group's field
     * @throws RuntimeException the store is down
     */
    private function group(KitGroupInput $input, array $path): KitGroup|InvalidInput
    {
        $name = KitName::from($input->name, [...$path, 'name']);
        if ($name instanceof InvalidInput) {
            return $name;
        }
        $lines = self::each($input->lines, [...$path, 'lines'], $this->line(...));

        return $lines instanceof InvalidInput ? $lines : new KitGroup($name, $lines);
    }

    /**
     * @param list<string> $path the bag's field
     * @throws RuntimeException the store is down
     */
    private function bag(KitBagInput $input, array $path): KitBag|InvalidInput
    {
        $name = KitName::from($input->name, [...$path, 'name']);
        if ($name instanceof InvalidInput) {
            return $name;
        }
        if ($input->liters !== null && ($input->liters <= 0 || $input->liters > KitBag::MAX_LITERS)) {
            return new InvalidInput('INVALID_LITERS', [...$path, 'liters'], 'A bag holds up to 500 liters.');
        }
        $itemId = $this->item($input->itemId, [...$path, 'itemId']);

        return $itemId instanceof InvalidInput ? $itemId : new KitBag($name, $input->liters, $itemId);
    }

    /**
     * @param array{string, string} $given
     * @param list<string> $path the fact's field
     */
    private static function fact(array $given, array $path): KitFact|InvalidInput
    {
        $name = KitName::from($given[0], [...$path, 'name']);
        if ($name instanceof InvalidInput) {
            return $name;
        }
        $value = KitName::from($given[1], [...$path, 'value']);

        return $value instanceof InvalidInput ? $value : new KitFact($name, $value);
    }

    /**
     * An item's id as given (blank: none), when there is such an item.
     *
     * @param list<string> $path
     * @throws RuntimeException the store is down
     */
    private function item(?string $id, array $path): string|InvalidInput|null
    {
        if ($id === null || trim($id) === '') {
            return null;
        }

        return $this->inventory->item($id) === null
            ? new InvalidInput('NO_SUCH_ITEM', $path, 'No such item')
            : $id;
    }

    /**
     * Each of a list read, or what is wrong with the first that is not right.
     *
     * @template TGiven
     * @template TRead of object|string
     * @param list<TGiven> $given
     * @param list<string> $path the list's field
     * @param callable(TGiven, list<string>): (TRead|InvalidInput) $read
     * @return list<TRead>|InvalidInput
     */
    private static function each(array $given, array $path, callable $read): array|InvalidInput
    {
        $all = [];
        foreach ($given as $index => $one) {
            $value = $read($one, [...$path, (string) $index]);
            if ($value instanceof InvalidInput) {
                return $value;
            }
            $all[] = $value;
        }

        return $all;
    }
}
