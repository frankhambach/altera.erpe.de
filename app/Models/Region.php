<?php

namespace App\Models;

use App\Support\HasNames;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** `color` is the region's map colour as six hex digits. */
class Region extends Model
{
    use HasNames;

    protected $fillable = ['color', 'continentId', 'slug'];

    public function continent(): BelongsTo
    {
        return $this->belongsTo(Continent::class);
    }

    /**
     * Polities that place themselves in this region. Members take their
     * parent's region and are not among them.
     */
    public function polities(): HasMany
    {
        return $this->hasMany(Polity::class);
    }

    public function quarters(): HasMany
    {
        return $this->hasMany(Quarter::class);
    }
}
