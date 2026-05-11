<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class MapController extends BaseController
{
    public function country(string $countrySlug, string $aspect = null)
    {
        return Inertia::render('ExploreMap', [
            'map' => fn () => $this->getMap($aspect),
            'country' => [
                'slug' => $countrySlug,
            ],
        ]);
    }

    public function map(string $aspect = null)
    {
        return Inertia::render('ExploreMap', [
            'map' => fn () => $this->getMap($aspect),
        ]);
    }

    private function findSubGroups(int $startId, Collection $subGroupIds, Collection $parentIds): array
    {
        $subGroups = collect();
        $stack = [$startId];
        $visited = [];

        while (! empty($stack)) {
            $id = array_pop($stack);
            if (isset($visited[$id])) {
                continue;
            }

            $visited[$id] = true;

            if ($subGroupIds->contains($id)) {
                $subGroups->push($id);
            } else {
                foreach ($parentIds[$id] ?? [] as $parentId) {
                    $stack[] = $parentId;
                }
            }
        }

        return $subGroups->unique()->values()->all();
    }

    private function getMap(?string $aspect = 'countries')
    {
        $aspect = $aspect ?? 'countries';
        $groups = collect();
        $cultures = collect();
        switch ($aspect) {
            case 'countries':
                $federalStates = DB::table('federal_states')
                    ->join('territory_names', fn (JoinClause $join) => $join->on('territory_names.territory_id', '=', 'federal_states.id')->on('territory_names.territory_type', '=', DB::raw('\'federal_state\'')))
                    ->select('federal_states.id', 'federal_states.slug', 'territory_names.name')->get();

                $groups = $federalStates->map(fn ($federalState) => [
                    'id' => $federalState->id,
                    'slug' => $federalState->slug,
                    'name' => $federalState->name,
                    'color' => 'ababab',
                    'subGroups' => [],
                ]);

                $territories = DB::table('cultures')
                    ->leftJoin('unitary_states', fn (JoinClause $join) => $join->on('unitary_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'unitary_state\'')))
                    ->leftJoin('federated_states', fn (JoinClause $join) => $join->on('federated_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'federated_state\'')))
                    ->leftJoin('federal_states', fn (JoinClause $join) => $join->on('federal_states.id', '=', 'federated_states.federal_state_id'))
                    ->leftJoin('dependencies', fn (JoinClause $join) => $join->on('dependencies.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'dependency\'')))
                    ->leftJoin('territory_flags as unitary_state_flags', fn (JoinClause $join) => $join->on('unitary_state_flags.territory_id', '=', 'unitary_states.id')->on('unitary_state_flags.territory_type', '=', DB::raw('\'unitary_state\'')))
                    ->whereIn('cultures.state_type', ['unitary_state', 'federated_state', 'dependency'])
                    ->select('cultures.id', DB::raw('coalesce(unitary_state_flags.shape) as shape'), 'federal_states.id as federal_state_id')
                    ->get();

                $cultures = $territories->map(fn ($territory) => [
                    'id' => $territory->id,
                    'flag' => [
                        'shape' => $territory->shape,
                    ],
                    'groups' => $territory->federal_state_id ? [$territory->federal_state_id] : [],
                    'subGroups' => [],
                ]);
                //dump($cultures);
                break;

            case 'languages':
                $languoids = DB::table('languoids')
                    ->leftJoin('languoid_representations', 'languoids.id', '=', 'languoid_representations.languoid_id')
                    ->leftJoin('languoid_sources', 'languoids.id', '=', 'languoid_sources.languoid_id')
                    ->select('languoids.id', 'languoids.slug', 'languoids.name', 'languoid_sources.iso_code', 'languoid_representations.color')
                    ->get()
                    ->keyBy('id');
                $relations = DB::table('languoids_languoids')->get();

                $parentIds = $relations->groupBy('child_languoid_id')->map(fn ($group) => $group->pluck('parent_languoid_id'));
                $childIds = $relations->groupBy('parent_languoid_id')->map(fn ($group) => $group->pluck('child_languoid_id'));

                $groups = $languoids
                    ->filter(fn ($languoid) => empty($parentIds->get($languoid->id) ?? []))
                    ->map(fn ($languoid) => [
                        'id' => $languoid->id,
                        'slug' => $languoid->slug,
                        'name' => $languoid->name,
                        'color' => $languoid->color ? Str::padLeft(dechex($languoid->color), 6, '0') : Str::substr(md5($languoid->name), 0, 6),
                        'subGroups' => ($childIds->get($languoid->id) ?? collect())->map(fn ($childId) => [
                            'id' => $childId,
                            'slug' => $languoids[$childId]->slug,
                            'name' => $languoids[$childId]->name,
                        ]),
                    ]);
                $subGroupIds = $groups->flatMap(fn ($group) => $group['subGroups'])->map(fn ($subGroup) => $subGroup['id'])->values();

                $territories = DB::table('cultures')
                    ->join('scripts', 'cultures.script_id', '=', 'scripts.id')
                    ->select('cultures.id', 'cultures.slug', 'cultures.languoid_id', 'scripts.name as scriptName')
                    ->get();

                $cultures = $territories->map(function ($territory) use ($languoids, $subGroupIds, $parentIds) {
                    $languoid = $languoids->get($territory->languoid_id);

                    return [
                        'id' => $territory->id,
                        'slug' => $territory->slug,
                        //'name' => $culture->state?->name?->name ?? null,
                        'languoid' => $languoid ? [
                            'id' => $languoid->id,
                            'slug' => $languoid->slug,
                            'name' => strpos($languoid->name, ' ') !== false ? substr($languoid->name, strrpos($languoid->name, ' ') + 1) : $languoid->name,
                            'code' => $languoid->iso_code,
                        ] : [],
                        'script' => $territory->scriptName,
                        'subGroups' => $languoid ? $this->findSubGroups($languoid->id, $subGroupIds, $parentIds) : [],
                    ];
                });

                break;
            case 'regions':
                $territories = DB::table('cultures')
                    ->leftJoin('unitary_states', fn (JoinClause $join) => $join->on('unitary_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'unitary_state\'')))
                    ->leftJoin('federated_states', fn (JoinClause $join) => $join->on('federated_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'federated_state\'')))
                    ->leftJoin('federal_states', fn (JoinClause $join) => $join->on('federal_states.id', '=', 'federated_states.federal_state_id'))
                    ->leftJoin('dependencies', fn (JoinClause $join) => $join->on('dependencies.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'dependency\'')))
                    ->leftJoin('countries as federal_state_countries', fn (JoinClause $join) => $join->on('federal_state_countries.state_id', '=', 'federal_states.id')->on('federal_state_countries.state_type', '=', DB::raw('\'federal_state\'')))
                    ->leftJoin('countries as unitary_state_countries', fn (JoinClause $join) => $join->on('unitary_state_countries.state_id', '=', 'unitary_states.id')->on('unitary_state_countries.state_type', '=', DB::raw('\'unitary_state\'')))
                    ->whereIn('cultures.state_type', ['unitary_state', 'federated_state', 'dependency'])
                    ->select('cultures.id', DB::raw('coalesce(dependencies.region_id, federal_state_countries.region_id, unitary_state_countries.region_id) as region_id'), DB::raw('coalesce(dependencies.area_id, federal_state_countries.area_id, unitary_state_countries.area_id) as area_id'))
                    ->get();

                $regions = DB::table('regions')
                    ->join('territory_names', fn (JoinClause $join) => $join->on('territory_names.territory_id', '=', 'regions.id')->on('territory_names.territory_type', '=', DB::raw('\'region\'')))
                    ->leftJoin('territory_representations', fn (JoinClause $join) => $join->on('territory_representations.territory_id', '=', 'regions.id')->on('territory_representations.territory_type', '=', DB::raw('\'region\'')))
                    ->select('regions.id', 'regions.slug', 'territory_names.name', 'territory_representations.color')
                    ->get();

                $subGroups = DB::query()->fromSub(DB::table('countries')
                    ->select('countries.region_id', 'countries.area_id')
                    ->distinct()
                    ->union(DB::table('dependencies')
                        ->select('dependencies.region_id', 'dependencies.area_id')
                        ->distinct()), 'territories')
                    ->leftJoin('areas', fn (JoinClause $join) => $join->on('areas.id', '=', 'territories.area_id'))
                    ->leftJoin('territory_names as area_names', fn (JoinClause $join) => $join->on('area_names.territory_id', '=', 'areas.id')->on('area_names.territory_type', '=', DB::raw('\'area\'')))
                    ->leftJoin('quarters', fn (JoinClause $join) => $join->on('quarters.id', '=', 'areas.quarter_id'))
                    ->leftJoin('territory_names as quarter_names', fn (JoinClause $join) => $join->on('quarter_names.territory_id', '=', 'quarters.id')->on('quarter_names.territory_type', '=', DB::raw('\'quarter\'')))
                    ->select('territories.region_id', 'territories.area_id', 'area_names.name as area_name', 'quarter_names.name as quarter_name')
                    ->get()
                    ->groupBy('region_id');
                $groups = $regions->map(fn ($region) => [
                    'id' => $region->id,
                    'slug' => $region->slug,
                    'name' => $region->name,
                    'color' => $region->color ? Str::padLeft(dechex($region->color), 6, '0') : Str::substr(md5($region->name), 0, 6),
                    'subGroups' => ($subGroups->get($region->id) ?? [])->map(fn ($subGroup) => [
                        'id' => $subGroup->area_id,
                        'name' => $subGroup->area_name,
                        'quarterName' => $subGroup->quarter_name,
                    ])->values()->all(),
                ]);

                $cultures = $territories->map(fn ($territory) => [
                    'id' => $territory->id,
                    'groups' => [$territory->region_id],
                    'subGroups' => [$territory->area_id],
                ]);

                break;
            case 'scripts':
                $scripts = DB::table('scripts')
                    ->leftJoin('script_sources', 'scripts.id', '=', 'script_sources.script_id')
                    ->select('scripts.id', 'scripts.slug', 'scripts.name', 'scripts.type', 'script_sources.iso_code')
                    ->get()
                    ->keyBy('id');
                $groups = $scripts->map(fn ($script) => [
                    'id' => $script->id,
                    'slug' => $script->slug,
                    'name' => $script->name,
                    'code' => $script->iso_code,
                    'color' => Str::substr(md5($script->name), 0, 6),
                    'type' => $script->type,
                    'subGroups' => [],
                ]);

                $territories = DB::table('cultures')
                    ->select('cultures.id', 'cultures.slug', 'cultures.script_id')
                    ->get();

                $cultures = $territories->map(fn ($territory) => [
                    'id' => $territory->id,
                    'slug' => $territory->slug,
                    'groups' => $territory->script_id ? [$territory->script_id] : [],
                    'subGroups' => [],
                ]);

                break;
            default:

                break;
        }

        return [
            'groups' => $groups->values()->all(),
            'cultures' => $cultures->values()->all(),
            'aspect' => $aspect,
        ];
    }
}
