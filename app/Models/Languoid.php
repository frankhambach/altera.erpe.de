<?php

namespace App\Models;

use App\Enums\Dimension;
use App\Enums\NodeKind;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Leaves out creoles and everything descending from one, such as a
     * creole's dialects.
     *
     * The closure connects a creole to every family it descends from, so a
     * family's descendants include creoles it only contributed to. Apply this
     * to count the family's own languages.
     */
    public function scopeOutsideCreoles(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($query) => $query
            ->selectRaw('1')
            ->from('node_ancestors as creole_line')
            ->join('nodes as creole', 'creole.id', '=', 'creole_line.ancestor_id')
            ->whereColumn('creole_line.descendant_id', 'nodes.id')
            ->where('creole.kind', NodeKind::Creole->value));
    }
}
