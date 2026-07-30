<?php

namespace App\Models;

use App\Enums\Resolution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

class TerritoryGeometry extends Model
{
    use HasFactory;
    use HasSpatial;

    protected $casts = [
        'geometry' => MultiPolygon::class,
        'resolution' => Resolution::class,
    ];

    protected $fillable = ['area', 'geometry', 'resolution'];

    public function territory()
    {
        return $this->morphTo();
    }
}
