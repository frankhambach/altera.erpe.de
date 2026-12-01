<?php

namespace App\Models;

use App\Support\HasNames;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quarter extends Model
{
    use HasNames;

    protected $fillable = ['regionId', 'slug'];

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
