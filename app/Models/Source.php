<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Source extends Model
{
    protected $fillable = [
        'business_id', 'type', 'url', 'file_path', 'original_name',
        'mime_type', 'status', 'extracted_text', 'error_message',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    // Facts that were extracted from this source.
    public function facts(): HasMany
    {
        return $this->hasMany(BusinessFact::class);
    }
}