<?php

namespace App\Models;

use App\Enums\Dimension;

/**
 * A node of the epidoxies dimension. Epidoxies share no names with religions
 * or sects and form no hierarchy, so they are a dimension of their own rather
 * than part of the religions graph.
 */
class Epidoxy extends Node
{
    public const DIMENSION = Dimension::Epidoxies;
}
