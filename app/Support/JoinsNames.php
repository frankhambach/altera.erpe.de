<?php

namespace App\Support;

use App\Enums\NameKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * Joins the default English name onto a raw query, for code that bypasses
 * Eloquent for speed.
 */
trait JoinsNames
{
    /**
     * Left joins `names as $as` for the row whose id is in `$idColumn`. `$type`
     * is the morph alias of what is named: `polity`, `node`, `region` and so on.
     */
    private function joinName(Builder $query, string $as, string $type, string $idColumn, NameKind $kind = NameKind::Short): Builder
    {
        return $query->leftJoin("names as $as", fn (JoinClause $join) => $join
            ->on("$as.named_id", '=', $idColumn)
            ->where("$as.named_type", '=', $type)
            ->where("$as.kind", '=', $kind->value)
            ->whereNull("$as.languoid_id"));
    }
}
