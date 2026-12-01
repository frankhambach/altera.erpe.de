<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The real-world counterpart of a node. Languages and scripts carry their
 * codes in an extension; religions and epidoxies need none.
 */
class Source extends Model
{
    protected $fillable = ['name', 'notes', 'wikidataId'];

    public function languoidSource(): HasOne
    {
        return $this->hasOne(LanguoidSource::class);
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function scriptSource(): HasOne
    {
        return $this->hasOne(ScriptSource::class);
    }
}
