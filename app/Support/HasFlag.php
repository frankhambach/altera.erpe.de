<?php

namespace App\Support;

use App\Models\TerritoryFlag;

trait HasFlag
{
    public function flag()
    {
        return $this->morphOne(TerritoryFlag::class, 'territory');
    }
}
