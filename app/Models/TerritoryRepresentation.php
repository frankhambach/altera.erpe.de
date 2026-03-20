<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class TerritoryRepresentation extends Model
{
    use HasFactory;

    protected $fillable = ['color'];

    public function territory()
    {
        return $this->morphTo();
    }
}
