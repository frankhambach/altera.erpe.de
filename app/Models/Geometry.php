<?php

namespace App\Models;

use App\Enums\Resolution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

/**
 * A polity's outline at one resolution. Only atomic polities have one; a
 * union's outline is the union of its members' and is never stored.
 */
class Geometry extends Model
{
    use HasSpatial;

    protected $casts = [
        'geometry' => MultiPolygon::class,
        'resolution' => Resolution::class,
    ];

    protected $fillable = ['geometry', 'resolution'];

    public function polity(): BelongsTo
    {
        return $this->belongsTo(Polity::class);
    }
}
