<?php

namespace App\Support;

use App\Models\TerritoryGeometry;

trait HasGeometry
{
    public function geometries()
    {
        return $this->morphMany(TerritoryGeometry::class, 'territory');
    }
}
