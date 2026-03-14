<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class Languoid extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug'];

    protected $with = ['source'];

    public function children()
    {
        return $this->belongsToMany(Languoid::class, 'languoids_languoids', 'parent_languoid_id', 'child_languoid_id');
    }

    public function cultures()
    {
        return $this->hasMany(Culture::class);
    }

    public function parents()
    {
        return $this->belongsToMany(Languoid::class, 'languoids_languoids', 'child_languoid_id', 'parent_languoid_id');
    }

    public function representation()
    {
        return $this->hasOne(LanguoidRepresentation::class);
    }

    public function source()
    {
        return $this->hasOne(LanguoidSource::class);
    }
}
