<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiGenerationLog extends Model
{
    protected $fillable = [
        'business_id', 'website_id', 'section', 'status',
        'prompt', 'response', 'error_message',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}