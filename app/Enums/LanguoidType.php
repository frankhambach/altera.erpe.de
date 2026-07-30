<?php

namespace App\Enums;

enum LanguoidType: string
{
    case Branch = 'branch';
    case Creole = 'creole';
    case Dialect = 'dialect';
    case Family = 'family';
    case Genus = 'genus';
    case Lect = 'lect';
}
