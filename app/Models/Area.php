<?php

namespace App\Models;

use App\Support\HasNames;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The lowest level of the geoscheme. An area that spans regions has no
 * quarter; its polities then carry their region themselves.
 */
class Area extends Model
{
    use HasNames;

    protected $fillable = ['quarterId', 'slug'];

    /**
     * Polities that place themselves in this area. Members take their parent's
     * area and are not among them.
     */
    public function polities(): HasMany
    {
        return $this->hasMany(Polity::class);
    }

    public function quarter(): BelongsTo
    {
        return $this->belongsTo(Quarter::class);
    }
}
