<?php

declare(strict_types = 1);

namespace App\Services\Docs\Markdown;

use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Node\StringContainerHelper;

/**
 * Adds dark theme support to local images kept in `light/` and `dark/` folders. For `/images/foo/light/a.png`,
 * a `/images/foo/dark/a.png` in the public directory is rendered next to it, and the stylesheet shows one
 * per theme. Images outside a `light/` folder, or without a dark twin, are left untouched.
 */
class DarkImageProcessor
{
    private const string LIGHT_IMAGE_PATTERN = '#^(/(?!/)(?:[^?\#/]+/)*)light/([^?\#/]+\.(?:png|jpe?g|webp|gif))$#i';

    public function __invoke(DocumentParsedEvent $event): void
    {
        $images = [];

        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Image) {
                $images[] = $node;
            }
        }

        foreach ($images as $image) {
            $darkUrl = $this->darkUrl($image->getUrl());

            if (is_null($darkUrl)) {
                continue;
            }

            $dark = new Image($darkUrl, StringContainerHelper::getChildText($image), $image->getTitle());

            $image->data->set('attributes/class', 'docs-image-light');
            $dark->data->set('attributes/class', 'docs-image-dark');
            $image->insertAfter($dark);
        }
    }

    private function darkUrl(string $url): ?string
    {
        if (preg_match(self::LIGHT_IMAGE_PATTERN, $url, $match) !== 1 || str_contains($url, '..')) {
            return null;
        }

        $darkUrl = "{$match[1]}dark/{$match[2]}";

        return is_file(public_path(ltrim($darkUrl, '/'))) ? $darkUrl : null;
    }
}
