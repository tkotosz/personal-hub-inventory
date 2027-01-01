<?php

declare(strict_types=1);

namespace App\Domain;

/** The owner's site: where it is. */
final readonly class Site
{
    private string $url;

    /** @param string $url such as https://example.org; empty when the hub has no site */
    public function __construct(string $url)
    {
        $this->url = rtrim($url, '/');
    }

    public function isThere(): bool
    {
        return $this->url !== '';
    }

    public function kitAt(string $slug): string
    {
        return "$this->url/gear/$slug";
    }

    public function smallPicture(string $name): string
    {
        return "$this->url/gear/$name/small";
    }

    public function largePicture(string $name): string
    {
        return "$this->url/gear/$name/large";
    }
}
