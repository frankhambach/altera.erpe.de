<?php

namespace App\Console\Concerns;

use App\Enums\Dimension;
use App\Models\Node;
use Illuminate\Support\Facades\DB;

/**
 * Empties what an importer is about to write, so that a rerun starts from
 * scratch instead of appending.
 */
trait ResetsTables
{
    /**
     * Deletes a dimension's nodes with their names. The nodes' edges, closure,
     * styles, sources and assignments go with them through their foreign keys;
     * names have none, so they are deleted here.
     */
    protected function purgeDimension(Dimension $dimension): void
    {
        $nodes = Node::query()->withoutGlobalScopes()->where('dimension', $dimension)->select('id');

        DB::table('names')->where('named_type', (new Node)->getMorphClass())->whereIn('named_id', $nodes)->delete();
        DB::table('nodes')->where('dimension', $dimension->value)->delete();
    }

    /** Deletes every row and restarts the ids at 1. */
    protected function resetTable(string $table): void
    {
        DB::table($table)->delete();
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("alter table $table auto_increment = 1");
        }
    }
}
