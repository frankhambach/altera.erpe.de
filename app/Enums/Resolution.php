<?php

namespace App\Enums;

/**
 * The precisions an arc is stored in. The globe draws `low`, `medium` and
 * `high`; `full` is the source map, from which areas are calculated.
 */
enum Resolution: string
{
    case Full = 'full';
    case High = 'high';
    case Low = 'low';
    case Medium = 'medium';
}
