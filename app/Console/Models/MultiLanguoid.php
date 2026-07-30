<?php

namespace App\Console\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class MultiLanguoid extends Model
{
    protected $fillable = ['name', 'languoid', 'type'];

    private $parents;

    private $sources;

    public function __construct(array $attributes = [])
    {
        $this->parents = new Collection();
        $this->sources = new Collection();
        parent::__construct($attributes);
    }

    public function parents(): Collection
    {
        return $this->parents;
    }

    public function sources(): Collection
    {
        return $this->sources;
    }
}
