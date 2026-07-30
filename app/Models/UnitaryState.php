<?php

namespace App\Models;

use App\Enums\UnitaryStateType;
use App\Support\HasDemonym;
use App\Support\HasFlag;
use App\Support\HasGeometry;
use App\Support\HasName;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class UnitaryState extends Model
{
    use HasDemonym;
    use HasFactory;
    use HasFlag;
    use HasGeometry;
    use HasName;

    protected $casts = [
        'type' => UnitaryStateType::class,
    ];

    protected $fillable = ['capital', 'slug', 'type'];

    public function country()
    {
        return $this->morphOne(Country::class, 'state');
    }

    public function culture()
    {
        return $this->morphOne(Culture::class, 'state');
    }
}
