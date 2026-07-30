<?php

namespace App\Enums;

enum LanguoidStatus: string
{
    case Endangered = 'endangered';
    case Extinct = 'extinct';
    case Resurging = 'resurging';
    case Revivable = 'revivable';
    case Safe = 'safe';
    case Unknown = 'unknown';
    case Vulnerable = 'vulnerable';
}
