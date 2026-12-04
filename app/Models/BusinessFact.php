<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['business_id', 'source_id', 'fact_key', 'value', 'evidence', 'confidence', 'status'])]
class BusinessFact extends Model
{
    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'confidence' => 'decimal:4',
        ];
    }

    /**
     * Get the business that owns the fact.
     *
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the source from which the fact was extracted.
     *
     * @return BelongsTo<BusinessSource, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(BusinessSource::class, 'source_id');
    }
}
