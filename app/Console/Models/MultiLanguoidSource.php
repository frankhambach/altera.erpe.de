<?php

namespace App\Console\Models;

use App\Enums\LanguoidStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class MultiLanguoidSource extends Model
{
    protected $casts = [
        'status' => LanguoidStatus::class,
    ];

    protected $fillable = ['glottologCode', 'isoCode', 'name', 'notes', 'status'];

    private $children;

    private $cultures;

    public function __construct(array $attributes = [])
    {
        $this->children = new Collection();
        $this->cultures = new Collection();
        parent::__construct($attributes);
    }

    public function children(): Collection
    {
        return $this->children;
    }

    public function cultures(): Collection
    {
        return $this->cultures;
    }
}
