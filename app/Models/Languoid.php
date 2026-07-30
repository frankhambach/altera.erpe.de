<?php

namespace App\Models;

use App\Enums\LanguoidType;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Languoid extends Model
{
    use HasFactory;

    protected $casts = [
        'type' => LanguoidType::class,
    ];

    protected $fillable = ['name', 'slug', 'type', 'family_languoid_id', 'genus_languoid_id'];

    protected $with = ['source'];

    public function children()
    {
        return $this->belongsToMany(Languoid::class, 'languoids_languoids', 'parent_languoid_id', 'child_languoid_id');
    }

    public function cultures()
    {
        return $this->hasMany(Culture::class);
    }

    public function family()
    {
        return $this->belongsTo(Languoid::class, 'family_languoid_id');
    }

    public function familyMembers()
    {
        return $this->hasMany(Languoid::class, 'family_languoid_id');
    }

    public function genus()
    {
        return $this->belongsTo(Languoid::class, 'genus_languoid_id');
    }

    public function genusMembers()
    {
        return $this->hasMany(Languoid::class, 'genus_languoid_id');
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
