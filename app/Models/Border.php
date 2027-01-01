<?php

namespace App\Models;

use App\Enums\BorderKind;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The border of a polity with one neighbour, on land, at sea or on lakes, as
 * seen from that polity. The neighbour has a row of its own, with the same
 * length and another bearing.
 *
 * `bearing` is the direction from the centre of the polity's land to the middle
 * of the border, in degrees clockwise from north. It means little where the
 * border runs all around the polity.
 *
 * Only atomic polities have borders, because only they have shapes.
 */
class Border extends Model
{
    public $timestamps = false;

    protected $casts = [
        'kind' => BorderKind::class,
    ];

    protected $fillable = ['bearing', 'kind', 'lengthKm', 'neighbourId', 'polityId'];

    public function neighbour(): BelongsTo
    {
        return $this->belongsTo(Polity::class, 'neighbour_id');
    }

    public function polity(): BelongsTo
    {
        return $this->belongsTo(Polity::class);
    }
}
