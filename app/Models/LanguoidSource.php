<?php

namespace App\Models;

use App\Enums\LanguoidStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LanguoidSource extends Model
{
    use HasFactory;

    protected $casts = [
        'status' => LanguoidStatus::class,
    ];

    protected $fillable = ['glottologCode', 'isoCode', 'linguasphereCode', 'name', 'notes', 'status', 'wikidataId'];

    public function languoid()
    {
        return $this->hasOne(Languoid::class);
    }
}
