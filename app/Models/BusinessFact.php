<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessFact extends Model
{
    protected $fillable = [
        'business_id', 'source_id', 'field_name', 'value',
        'value_key', 'evidence', 'status',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    // The source this fact was found in. It is empty for facts the user typed.
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}