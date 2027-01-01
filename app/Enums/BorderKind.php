<?php

namespace App\Enums;

/**
 * Where two polities border each other: on land, at sea, or on a lake they
 * share.
 */
enum BorderKind: string
{
    case Lake = 'lake';
    case Land = 'land';
    case Sea = 'sea';

    /** The shapes whose common arcs are borders of this kind. */
    public function shapeKind(): ShapeKind
    {
        return match ($this) {
            self::Lake => ShapeKind::Lakes,
            self::Land => ShapeKind::Land,
            self::Sea => ShapeKind::Sea,
        };
    }
}
