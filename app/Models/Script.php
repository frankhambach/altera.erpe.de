<?php

namespace App\Models;

use App\Enums\Dimension;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A node of the scripts dimension. Scripts form no hierarchy. */
class Script extends Node
{
    public const DIMENSION = Dimension::Scripts;

    public function typology(): HasOne
    {
        return $this->hasOne(ScriptTypology::class);
    }
}
