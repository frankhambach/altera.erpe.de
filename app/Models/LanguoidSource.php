<?php

namespace App\Models;

use App\Enums\LanguoidStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A language's real-world codes and endangerment status. */
class LanguoidSource extends Model
{
    protected $casts = [
        'status' => LanguoidStatus::class,
    ];

    protected $fillable = ['glottologCode', 'isoCode', 'linguasphereCode', 'status'];

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
