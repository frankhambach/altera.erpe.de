<?php

namespace App\Console\Models;

use App\Enums\NodeLevel;

/**
 * What the language importer takes a staged languoid to be while it reads the
 * sheets. It is not stored: the node keeps only its level, and the graph
 * rebuild derives the kind from the edges.
 */
enum LanguoidType: string
{
    case Branch = 'branch';
    case Creole = 'creole';
    case Dialect = 'dialect';
    case Family = 'family';
    case Genus = 'genus';
    case Lect = 'lect';

    public function level(): NodeLevel
    {
        return match ($this) {
            self::Branch, self::Family, self::Genus => NodeLevel::Group,
            self::Creole, self::Dialect, self::Lect => NodeLevel::Language,
        };
    }
}
