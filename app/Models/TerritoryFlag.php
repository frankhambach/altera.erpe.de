<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TerritoryFlag extends Model
{
    use HasFactory;

    protected $fillable = ['attribution', 'shape'];

    public function culture()
    {
        return $this->belongsTo(Culture::class);
    }
}
