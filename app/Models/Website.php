<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Website extends Model
{
    protected $fillable = ['business_id', 'slug', 'template', 'status', 'content', 'published_at'];

    // "Casting" converts a column automatically between database and PHP types.
    protected function casts(): array
    {
        return [
            'content' => 'array',          // JSON text <-> PHP array
            'published_at' => 'datetime',
        ];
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