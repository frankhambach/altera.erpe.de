<?php

namespace App\Console\Models;

use App\Enums\LanguoidStatus;
use App\Models\Polity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class MultiLanguoidSource extends Model
{
    protected $casts = [
        'status' => LanguoidStatus::class,
    ];

    protected $fillable = ['glottologCode', 'isoCode', 'name', 'notes', 'status'];

    private $children;

    private $polities;

    public function __construct(array $attributes = [])
    {
        $this->children = new Collection;
        $this->polities = new Collection;
        parent::__construct($attributes);
    }

    public function children(): Collection
    {
        return $this->children;
    }

    /** @return Collection<int, Polity> the polities speaking this languoid */
    public function polities(): Collection
    {
        return $this->polities;
    }
}
