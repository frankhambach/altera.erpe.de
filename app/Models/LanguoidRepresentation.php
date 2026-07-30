<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class LanguoidRepresentation extends Model
{
    use HasFactory;

    protected $fillable = ['color', 'narrative', 'languoid_id'];

    public function languoid()
    {
        return $this->hasOne(Languoid::class);
    }
}
