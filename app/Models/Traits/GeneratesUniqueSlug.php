<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use Illuminate\Support\Str;

trait GeneratesUniqueSlug
{
    /**
     * Builds a slug from the name with a random four-character suffix, retrying until no row of the model uses it.
     */
    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);

        do {
            $slug = $base . '-' . Str::lower(Str::random(4));
        } while (static::query()->where('slug', $slug)->exists());

        return $slug;
    }
}
