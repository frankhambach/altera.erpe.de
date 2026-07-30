<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Sect extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug'];

    public function cultures()
    {
        return $this->hasMany(Culture::class);
    }

    public function religion()
    {
        return $this->belongsTo(Religion::class);
    }
}
