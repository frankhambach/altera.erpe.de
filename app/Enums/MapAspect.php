<?php

namespace App\Enums;

enum MapAspect: string
{
    case Languages = 'languages';
    case None = 'none';
    case Regions = 'regions';
    case Religions = 'religions';
    case Scripts = 'scripts';
}
