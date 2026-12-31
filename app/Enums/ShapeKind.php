<?php

namespace App\Enums;

/**
 * What a shape outlines: a polity's land, its waters at sea or on lakes, or a
 * thematic zone such as a climate.
 */
enum ShapeKind: string
{
    case Lakes = 'lakes';
    case Land = 'land';
    case Sea = 'sea';
    case Zone = 'zone';
}
