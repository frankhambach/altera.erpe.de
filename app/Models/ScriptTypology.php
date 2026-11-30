<?php

namespace App\Models;

use App\Enums\ScriptCase;
use App\Enums\ScriptFitting;
use App\Enums\ScriptFlow;
use App\Enums\ScriptFormat;
use App\Enums\ScriptHorizontalOrientation;
use App\Enums\ScriptType;
use App\Enums\ScriptVerticalOrientation;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How a script is written. `code` is the in-universe script code. */
class ScriptTypology extends Model
{
    protected $casts = [
        'case' => ScriptCase::class,
        'fitting' => ScriptFitting::class,
        'flow' => ScriptFlow::class,
        'format' => ScriptFormat::class,
        'horizontal_orientation' => ScriptHorizontalOrientation::class,
        'type' => ScriptType::class,
        'vertical_orientation' => ScriptVerticalOrientation::class,
    ];

    protected $fillable = ['case', 'code', 'fitting', 'flow', 'format', 'horizontalOrientation', 'type', 'verticalOrientation'];

    public function script(): BelongsTo
    {
        return $this->belongsTo(Script::class, 'node_id');
    }
}
