<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Business extends Model
{
    // Columns we allow to be filled in bulk.
    protected $fillable = ['user_id', 'name', 'name_normalized', 'city'];

    // Makes a "comparison version" of a name so we can spot duplicates.
    // "Sharma Bakery!" and "sharma  bakery" both become "sharmabakery".
    // \p{L} = any letter in any language, \p{N} = any number, so Hindi and Gujarati names work too.
    public static function normalizeName(string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }

    // Many businesses belong to one user.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // One business has many sources.
    public function sources(): HasMany
    {
        return $this->hasMany(Source::class);
    }

    // One business has many facts.
    public function facts(): HasMany
    {
        return $this->hasMany(BusinessFact::class);
    }

    // One business has one website.
    public function website(): HasOne
    {
        return $this->hasOne(Website::class);
    }
}