<?php

namespace App\Models;

use App\Enums\Dimension;
use App\Enums\NodeKind;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A node of the languages dimension: a language (lect, dialect, creole) or a
 * group of languages (family, genus, branch).
 */
class Languoid extends Node
{
    public const DIMENSION = Dimension::Languages;

    /**
     * The families this languoid belongs to, itself included if it is one. One
     * for most languoids; a creole has one per parent line.
     */
    public function families(): BelongsToMany
    {
        return $this->ancestors()->where('nodes.kind', NodeKind::Family);
    }

    /** The genera this languoid belongs to, itself included if it is one. */
    public function genera(): BelongsToMany
    {
        return $this->ancestors()->where('nodes.kind', NodeKind::Genus);
    }
}
