<?php

namespace App\Models;

use App\Enums\Dimension;

/** A node of the religions dimension: a religion, or one of its sects. */
class Faith extends Node
{
    public const DIMENSION = Dimension::Religions;
}
