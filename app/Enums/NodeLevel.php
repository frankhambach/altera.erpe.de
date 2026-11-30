<?php

namespace App\Enums;

/**
 * What a taxonomy node is, independent of where it sits in the graph: a
 * language or a group of languages, a religion or a sect.
 *
 * The importer knows a node's level when it creates it, and regrouping the
 * graph does not change it. The graph's shape alone cannot recover it: a lect
 * with dialects and a branch with lects are both inner nodes with leaf
 * children.
 */
enum NodeLevel: string
{
    case Epidoxy = 'epidoxy';
    case Group = 'group';
    case Language = 'language';
    case Religion = 'religion';
    case Script = 'script';
    case Sect = 'sect';
}
