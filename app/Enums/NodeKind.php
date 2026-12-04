<?php

namespace App\Enums;

/**
 * Where a taxonomy node sits, derived from its level and its edges whenever
 * the graph is rebuilt. Never written anywhere else.
 *
 * Only languages distinguish kinds beyond their level. For every other
 * dimension the kind repeats the level.
 */
enum NodeKind: string
{
    /** Any other language group. */
    case Branch = 'branch';

    /** A language with several parents. */
    case Creole = 'creole';

    /** A language whose one parent is a language. */
    case Dialect = 'dialect';
    case Epidoxy = 'epidoxy';

    /** A language group with no parent. */
    case Family = 'family';

    /** A language group whose parent is a family. */
    case Genus = 'genus';

    /** A language with one parent, which is a group. */
    case Lect = 'lect';
    case Religion = 'religion';
    case Script = 'script';
    case Sect = 'sect';
}
