<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class Culture extends Model
{
    use HasFactory;

    protected $fillable = ['area', 'population', 'slug'];

    public function epidoxy()
    {
        return $this->belongsTo(Epidoxy::class);
    }

    public function languoid()
    {
        return $this->belongsTo(Languoid::class);
    }

    public function script()
    {
        return $this->belongsTo(Script::class);
    }

    public function sect()
    {
        return $this->belongsTo(Sect::class);
    }

    public function state()
    {
        return $this->morphTo();
    }
}
