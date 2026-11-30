<?php

namespace App\Models;

use App\Support\HasNames;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Continent extends Model
{
    use HasNames;

    protected $fillable = ['landmassId', 'slug'];

    public function landmass(): BelongsTo
    {
        return $this->belongsTo(Landmass::class);
    }

    public function regions(): HasMany
    {
        return $this->hasMany(Region::class);
    }
}
