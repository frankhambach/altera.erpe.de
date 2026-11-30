<?php

namespace App\Models;

use App\Enums\FlagShape;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A polity's flag. The image is `flags/<polity slug>.svg` on the public disk;
 * the row records its shape and who drew it.
 */
class Flag extends Model
{
    protected $casts = [
        'shape' => FlagShape::class,
    ];

    protected $fillable = ['attribution', 'shape'];

    public function polity(): BelongsTo
    {
        return $this->belongsTo(Polity::class);
    }
}
