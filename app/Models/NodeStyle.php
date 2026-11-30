<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Editorial presentation of a node: its map colour as six hex digits, and for
 * language families a narrative of where they are spoken.
 */
class NodeStyle extends Model
{
    protected $fillable = ['color', 'narrative'];

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }
}
