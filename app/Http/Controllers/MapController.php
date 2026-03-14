<?php

namespace App\Http\Controllers;

use App\Models\Culture;
use App\Models\Dependency;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;

class MapController extends BaseController
{
    public function data(Request $request)
    {
        $perPage = (int) $request->query('per_page', 100);
        $page = (int) $request->query('page', 1);

        // Paginate cultures with only the relations we need for the page
        $query = Culture::with([
            'languoid.source',
            'script',
            'state.geometries' => function ($q) {
                $q->where('resolution', 'low')
                    ->select(['id', 'territory_id', 'territory_type', 'land']);
            },
        ])->orderBy('slug');

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $cultures = $paginator->items();

        // Collect start languoid ids referenced on this page
        $startIds = collect($cultures)->pluck('languoid.id')->filter()->unique()->values()->all();

        // We'll collect genuses per start languoid id: startId => [genusId, ...]
        $startGenusMap = [];

        if (! empty($startIds)) {
            $placeholders = implode(',', array_fill(0, count($startIds), '?'));

            // Recursive CTE walks ancestors up to depth 12 and carries the immediate child
            // (next_down) used to reach each ancestor. When the ancestor has no parent
            // (i.e. is a family), next_down is the immediate child under that family
            // => the genus. We therefore only select start_id and next_down (genus_id).
            $sql = "WITH RECURSIVE ancestors AS (
                SELECT ll.child_languoid_id AS start_id,
                       ll.parent_languoid_id AS ancestor_id,
                       ll.child_languoid_id    AS next_down,
                       1 AS depth
                FROM languoids_languoids ll
                WHERE ll.child_languoid_id IN ($placeholders)

                UNION ALL

                SELECT a.start_id,
                       ll.parent_languoid_id AS ancestor_id,
                       ll.child_languoid_id  AS next_down,
                       a.depth + 1 AS depth
                FROM languoids_languoids ll
                JOIN ancestors a ON ll.child_languoid_id = a.ancestor_id
                WHERE a.depth < 12
            )
            SELECT a.start_id, a.next_down AS genus_id
            FROM ancestors a
            LEFT JOIN languoids_languoids possible_parent ON possible_parent.child_languoid_id = a.ancestor_id
            WHERE possible_parent.child_languoid_id IS NULL
            ";

            $rows = DB::select($sql, $startIds);

            foreach ($rows as $r) {
                $start = (int) $r->start_id;
                $genus = isset($r->genus_id) ? (int) $r->genus_id : null;
                if ($genus !== null) {
                    $startGenusMap[$start][] = $genus;
                }
            }

            // Deduplicate genus ids per start
            foreach ($startGenusMap as $sid => $ids) {
                $startGenusMap[$sid] = array_values(array_unique($ids));
            }
        }

        // Determine which Languoid ids we must load to render the page
        /*$neededLanguoidIds = [];
        foreach ($startGenusMap as $start => $subGroupIds) {
            $neededLanguoidIds[] = $start;
            foreach ($subGroupIds as $g) {
                $neededLanguoidIds[] = $g;
            }
        }
        $neededLanguoidIds = array_values(array_unique($neededLanguoidIds));*/

        // Load only the needed Languoid models (with source)
        /*$languoids = [];
        if (! empty($neededLanguoidIds)) {
            $languoids = Languoid::with('source')->whereIn('id', $neededLanguoidIds)->get()->keyBy('id');
        }*/

        // Build payload for the page
        $payload = [];
        foreach ($cultures as $culture) {
            $l = $culture->languoid;
            $languoidData = [];
            $subGroupIds = [];

            if ($l) {
                $name = $l->name;
                // if $name has a space then set $name to the part after the last space
                if (strpos($name, ' ') !== false) {
                    $name = substr($name, strrpos($name, ' ') + 1);
                }

                $languoidData = [
                    'id' => $l->id,
                    'slug' => $l->slug,
                    'name' => $name,
                    'code' => $l->source->isoCode ?? null,
                ];

                $subGroupIds = $startGenusMap[$l->id] ?? [];
            }

            $name = $culture->state ? $culture->state->name->name : '';
            $countryName = '';
            if ($culture->state->federalState) {
                $countryName = $culture->state->federalState->name->name;
            } elseif ($culture->state instanceof Dependency) {
                $countryName = $culture->state->country->state->name->name;
            }

            $payload[] = [
                'id' => $culture->id,
                'name' => $name,
                'countryName' => $countryName,
                'slug' => $culture->state ? $culture->state->slug : null,
                'geometry' => $culture->state && $culture->state->geometries->count() > 0 ? ['land' => $culture->state->geometries[0]->land] : [],
                'languoid' => $languoidData,
                'script' => $culture->script?->name,
                // families intentionally omitted here; only genuses are returned
                'subGroups' => $subGroupIds,
            ];
        }

        return response()->json([
            'data' => $payload,
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
