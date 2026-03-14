<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class LanguoidSource extends Model
{
    use HasFactory;

    protected $fillable = ['glottologCode', 'isoCode', 'linguasphereCode', 'name', 'notes', 'wikidataId'];

    public function languoid()
    {
        return $this->hasOne(Languoid::class);
    }
}
