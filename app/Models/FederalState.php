<?php

namespace App\Models;

use App\Enums\FederalStateType;
use App\Support\HasDemonym;
use App\Support\HasGeometry;
use App\Support\HasName;
use App\Support\HasOfficialName;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class FederalState extends Model
{
    use HasDemonym;
    use HasFactory;
    use HasGeometry;
    use HasName;
    use HasOfficialName;

    protected $casts = [
        'type' => FederalStateType::class,
    ];

    protected $fillable = ['slug', 'type'];

    protected $with = ['demonym', 'federatedStates', 'name', 'officialName'];

    public function country()
    {
        return $this->morphOne(Country::class, 'state');
    }

    public function culture()
    {
        return $this->morphOne(Culture::class, 'state');
    }

    public function federatedStates()
    {
        return $this->hasMany(FederatedState::class);
    }
}
