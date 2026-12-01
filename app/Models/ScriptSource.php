<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A script's real-world codes. */
class ScriptSource extends Model
{
    protected $fillable = ['isoCode', 'omniglotCode'];

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
