<?php

namespace App\Models;

use App\Support\HasNames;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The top of the geoscheme. */
class Landmass extends Model
{
    use HasNames;

    protected $fillable = ['slug'];

    public function continents(): HasMany
    {
        return $this->hasMany(Continent::class);
    }
}
