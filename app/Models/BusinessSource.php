<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['business_id', 'type', 'source_url', 'file_path', 'extracted_text'])]
class BusinessSource extends Model
{
    /**
     * Get the business that owns the source.
     *
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the facts extracted from the source.
     *
     * @return HasMany<BusinessFact, $this>
     */
    public function facts(): HasMany
    {
        return $this->hasMany(BusinessFact::class, 'source_id');
    }
}
