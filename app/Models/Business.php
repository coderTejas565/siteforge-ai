<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'city', 'description', 'slug'])]
class Business extends Model
{
    /**
     * Get the sources for the business.
     *
     * @return HasMany<BusinessSource, $this>
     */
    public function sources(): HasMany
    {
        return $this->hasMany(BusinessSource::class);
    }

    /**
     * Get the facts for the business.
     *
     * @return HasMany<BusinessFact, $this>
     */
    public function facts(): HasMany
    {
        return $this->hasMany(BusinessFact::class);
    }
}
