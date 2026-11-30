<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Website extends Model
{
    protected $fillable = [
        'business_id', 'slug', 'template', 'status',
        'content', 'published_content', 'published_at',
    ];

    // "Casting" converts a column automatically between database and PHP types.
    protected function casts(): array
    {
        return [
            'content' => 'array',              // the draft: JSON text <-> PHP array
            'published_content' => 'array',    // the live copy
            'published_at' => 'datetime',
        ];
    }

    // Makes a URL-friendly name that no other website uses yet.
    // "Sharma Bakery" -> "sharma-bakery", and if that is taken -> "sharma-bakery-2".
    public static function makeUniqueSlug(string $name): string
    {
        // Str::slug turns text into lower-case words joined by hyphens.
        // Names with no usable letters (for example only symbols) become "site".
        $base = rtrim(mb_substr(Str::slug($name), 0, 60), '-');

        if ($base === '') {
            $base = 'site';
        }

        $slug = $base;
        $counter = 2;

        while (self::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    // The ids of the photos that are listed in the content AND still exist for this business.
    // Pass the live content to check the published site. Without it, the draft is checked.
    public function photoIds(?array $content = null): array
    {
        $content = $content ?? $this->content;

        $listedIds = $content['gallery']['image_ids'] ?? [];

        if ($listedIds === []) {
            return [];
        }

        return Source::where('business_id', $this->business_id)
            ->where('type', 'image')
            ->whereIn('id', $listedIds)
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(WebsiteRevision::class);
    }
}