<?php

namespace App\Support\Graph;

use App\Enums\Dimension;
use App\Enums\NodeKind;
use App\Enums\NodeLevel;
use App\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Derives everything about a taxonomy that follows from its edges: the
 * closure table `node_ancestors` and the cached `nodes.kind`.
 *
 * `node_edges` is the source of truth. Call `rebuild()` after anything that
 * changes a dimension's nodes or edges; until then the closure and the kinds
 * describe the graph as it was.
 */
class NodeGraph
{
    private const CHUNK = 1000;

    /**
     * Rebuilds the closure and the kinds of one dimension, in one
     * transaction. Throws if the edges form a cycle or cross into another
     * dimension.
     */
    public function rebuild(Dimension $dimension): void
    {
        $nodes = DB::table('nodes')
            ->where('dimension', $dimension->value)
            ->pluck('level', 'id')
            ->map(fn (string $level) => NodeLevel::from($level))
            ->all();

        $parents = $this->parentsOf($dimension, $nodes);
        $this->assertAcyclic($parents, $nodes);
        $closure = $this->closure($parents, array_keys($nodes));
        $kinds = $this->kinds($dimension, $nodes, $parents);

        DB::transaction(function () use ($dimension, $closure, $kinds) {
            DB::table('node_ancestors')
                ->whereIn('descendant_id', DB::table('nodes')->select('id')->where('dimension', $dimension->value))
                ->delete();
            foreach (array_chunk($closure, self::CHUNK) as $rows) {
                DB::table('node_ancestors')->insert($rows);
            }

            $idsByKind = [];
            foreach ($kinds as $id => $kind) {
                $idsByKind[$kind->value][] = $id;
            }
            foreach ($idsByKind as $kind => $ids) {
                foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                    DB::table('nodes')->whereIn('id', $chunk)->update(['kind' => $kind]);
                }
            }
        });
    }

    /**
     * @param  array<int, int[]>  $parents
     * @param  array<int, NodeLevel>  $nodes
     */
    private function assertAcyclic(array $parents, array $nodes): void
    {
        $state = [];
        foreach (array_keys($nodes) as $start) {
            if (isset($state[$start])) {
                continue;
            }

            // Iterative depth-first search: the stack holds each node with the
            // index of the next parent to visit, and is itself the current path.
            $stack = [[$start, 0]];
            $state[$start] = 'open';
            while ($stack !== []) {
                [$id, $next] = $stack[array_key_last($stack)];
                $nodeParents = $parents[$id] ?? [];
                if ($next === count($nodeParents)) {
                    $state[$id] = 'done';
                    array_pop($stack);

                    continue;
                }

                $stack[array_key_last($stack)][1]++;
                $parent = $nodeParents[$next];
                if (($state[$parent] ?? null) === 'open') {
                    $path = array_column($stack, 0);
                    $cycle = array_slice($path, array_search($parent, $path, true));
                    $cycle[] = $parent;
                    throw new DomainRuleViolation('The taxonomy has a cycle: '.$this->describe($cycle).'.');
                }
                if (! isset($state[$parent])) {
                    $state[$parent] = 'open';
                    $stack[] = [$parent, 0];
                }
            }
        }
    }

    /**
     * One row per node and ancestor, with the length of the shortest path
     * between them, and a row for every node itself at depth 0.
     *
     * @param  array<int, int[]>  $parents
     * @param  int[]  $ids
     * @return array<int, array{ancestor_id: int, descendant_id: int, depth: int}>
     */
    private function closure(array $parents, array $ids): array
    {
        $rows = [];
        foreach ($ids as $id) {
            $depths = [$id => 0];
            $frontier = [$id];
            for ($depth = 1; $frontier !== []; $depth++) {
                $next = [];
                foreach ($frontier as $node) {
                    foreach ($parents[$node] ?? [] as $parent) {
                        if (! isset($depths[$parent])) {
                            $depths[$parent] = $depth;
                            $next[] = $parent;
                        }
                    }
                }
                $frontier = $next;
            }

            foreach ($depths as $ancestor => $depth) {
                $rows[] = ['ancestor_id' => $ancestor, 'descendant_id' => $id, 'depth' => $depth];
            }
        }

        return $rows;
    }

    /** @param  int[]  $ids */
    private function describe(array $ids): string
    {
        $slugs = DB::table('nodes')->whereIn('id', $ids)->pluck('slug', 'id');

        return implode(' → ', array_map(fn (int $id) => $slugs[$id] ?? "#{$id}", $ids));
    }

    /**
     * @param  array<int, NodeLevel>  $nodes
     * @param  array<int, int[]>  $parents
     * @return array<int, NodeKind>
     */
    private function kinds(Dimension $dimension, array $nodes, array $parents): array
    {
        if ($dimension !== Dimension::Languages) {
            return array_map(fn (NodeLevel $level) => NodeKind::from($level->value), $nodes);
        }

        $isFamily = fn (int $id) => $nodes[$id] === NodeLevel::Group && ($parents[$id] ?? []) === [];

        $kinds = [];
        foreach ($nodes as $id => $level) {
            $nodeParents = $parents[$id] ?? [];
            $kinds[$id] = match (true) {
                $level === NodeLevel::Group && $nodeParents === [] => NodeKind::Family,
                $level === NodeLevel::Group && array_filter($nodeParents, $isFamily) !== [] => NodeKind::Genus,
                $level === NodeLevel::Group => NodeKind::Branch,
                // A creole's parents are languages too, so this must come before the dialect rule.
                count($nodeParents) > 1 => NodeKind::Creole,
                count($nodeParents) === 1 && $nodes[$nodeParents[0]] === NodeLevel::Language => NodeKind::Dialect,
                default => NodeKind::Lect,
            };
        }

        return $kinds;
    }

    /**
     * @param  array<int, NodeLevel>  $nodes
     * @return array<int, int[]> each node's parent ids
     */
    private function parentsOf(Dimension $dimension, array $nodes): array
    {
        $edges = DB::table('node_edges')
            ->join('nodes as child', 'child.id', '=', 'node_edges.child_id')
            ->join('nodes as parent', 'parent.id', '=', 'node_edges.parent_id')
            ->where(fn ($query) => $query->where('child.dimension', $dimension->value)->orWhere('parent.dimension', $dimension->value))
            ->select('node_edges.parent_id', 'node_edges.child_id')
            ->get();

        $parents = [];
        foreach ($edges as $edge) {
            if (! isset($nodes[$edge->child_id], $nodes[$edge->parent_id])) {
                throw new DomainRuleViolation(
                    "The edge {$this->describe([$edge->parent_id, $edge->child_id])} crosses out of the {$dimension->value} dimension."
                );
            }
            $parents[$edge->child_id][] = $edge->parent_id;
        }

        return $parents;
    }
}
