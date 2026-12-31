<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A kit as given, whole (`KitFields` reads it). */
final readonly class KitInput
{
    /**
     * @param list<array{string, string}> $facts a name and a value each
     * @param list<string> $variants
     * @param list<KitBagInput> $bags
     * @param list<KitGroupInput> $groups
     */
    public function __construct(
        public string $name,
        public ?string $text = null,
        public ?string $describesItemId = null,
        public array $facts = [],
        public array $variants = [],
        public array $bags = [],
        public array $groups = [],
    ) {
    }
}
