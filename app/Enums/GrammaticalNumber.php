<?php

namespace App\Enums;

enum GrammaticalNumber: string
{
    case None = 'none';
    case Plural = 'plural';
    case Singular = 'singular';
}
