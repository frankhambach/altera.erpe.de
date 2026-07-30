<?php

namespace App\Http\Controllers;

use App\Enums\LanguoidType;
use App\Models\Area;
use App\Models\Culture;
use App\Models\Dependency;
use App\Models\FederalState;
use App\Models\FederatedState;
use App\Models\Languoid;
use App\Models\LanguoidSource;
use App\Models\Region;
use App\Models\TerritoryName;
use App\Models\TerritoryOfficialName;
use App\Models\UnitaryState;
use Illuminate\Database\Eloquent\Relations\MorphTo;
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
            'country' => fn () => $this->getCountry($countrySlug),
        ]);
    }

    public function map(string $aspect = null)
    {
        return Inertia::render('ExploreMap', [
            'map' => fn () => $this->getMap($aspect),
            'country' => fn () => null,
        ]);
    }

    private function addDependencyDistribution(Dependency $dependency, Collection &$continents, Collection &$regions, Collection &$areas, Collection &$countries): void
    {
        $continents->push($dependency->region->continent);
        $regions->push($dependency->region);
        $areas->push($dependency->area);
        $countries->push($dependency);
    }

    private function addFederatedStateDistribution(FederatedState $state, Collection &$continents, Collection &$regions, Collection &$areas, Collection &$countries): void
    {
        $continents->push($state->federalState->country->region->continent);
        $regions->push($state->federalState->country->region);
        $areas->push($state->federalState->country->area);
        $countries->push($state);
    }

    private function addStateDistribution(UnitaryState $state, Collection &$continents, Collection &$regions, Collection &$areas, Collection &$countries): void
    {
        $continents->push($state->country->region->continent);
        $regions->push($state->country->region);
        $areas->push($state->country->area);
        $countries->push($state);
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

    private function getCountry(string $countrySlug)
    {
        $culture = Culture::with(['languoid', 'languoid.family.representation', 'script', 'script.source', 'state' => function (MorphTo $morphTo) {
            $morphTo->morphWith([
                UnitaryState::class => ['name', 'country.area.name', 'country.region.name', 'flag'],
                FederalState::class => ['name', 'country.area.name', 'country.region.name', 'flag'],
                FederatedState::class => ['name', 'federalState.name', 'federalState.country.area.name', 'federalState.country.region.name', 'flag'],
                Dependency::class => ['country.state.name', 'area.name', 'region.name', 'region.continent.name', 'region.continent.landmass.name', 'flag'],
            ]);
        }])->where('slug', '=', $countrySlug)->first();

        $territory = match ($culture->stateType) {
            'federated_state' => [
                'federatedState' => [
                    'name' => $this->serializeTerritoryName($culture->state->name),
                    'capital' => $culture->state->capital,
                    'flag' => $culture->state->flag ? $culture->state->flag->only('attribution', 'shape') : [],
                    'federalState' => [
                        'name' => $this->serializeTerritoryName($culture->state->federalState->name),
                        'officialName' => $this->serializeTerritoryName($culture->state->federalState->officialName),
                        'area' => [
                            'name' => $this->serializeTerritoryName($culture->state->federalState->country->area->name),
                        ],
                        ...$this->serializeGeoScheme($culture->state->federalState->country->area, $culture->state->federalState->country->region),
                    ],
                ],
            ],
            'unitary_state' => [
                'unitaryState' => [
                    'name' => $this->serializeTerritoryName($culture->state->name),
                    'capital' => $culture->state->country->capital,
                    'flag' => $culture->state->flag ? $culture->state->flag->only('attribution', 'shape') : [],
                    'type' => $culture->state->type,
                    ...$this->serializeGeoScheme($culture->state->country->area, $culture->state->country->region),
                ],
            ],
            'dependency' => [
                'dependency' => [
                    'name' => $this->serializeTerritoryName($culture->state->name),
                    'capital' => $culture->state->capital,
                    'flag' => $culture->state->flag ? $culture->state->flag->only('attribution', 'shape') : [],
                    'state' => [
                        'name' => $this->serializeTerritoryName($culture->state->country->state->name),
                        'capital' => $culture->state->country->state->capital,
                    ],
                    ...$this->serializeGeoScheme($culture->state->area, $culture->state->region),
                ],
            ],
        };

        $languoidInfo = null;
        if ($culture->languoid) {
            // We'll collect genuses per start languoid id: startId => [genusId, ...]
            $startGenusMap = [];

            // Recursive CTE walks ancestors up to depth 12 and carries the immediate child
            // (next_down) used to reach each ancestor. When the ancestor has no parent
            // (i.e. is a family), next_down is the immediate child under that family
            // => the genus. We therefore only select start_id and next_down (genus_id).
            $sql = 'WITH RECURSIVE ancestors AS (
                SELECT ll.child_languoid_id AS start_id,
                       ll.parent_languoid_id AS ancestor_id,
                       ll.child_languoid_id    AS next_down,
                       1 AS depth
                FROM languoids_languoids ll
                WHERE ll.child_languoid_id = ?

                UNION ALL

                SELECT a.start_id,
                       ll.parent_languoid_id AS ancestor_id,
                       ll.child_languoid_id  AS next_down,
                       a.depth + 1 AS depth
                FROM languoids_languoids ll
                JOIN ancestors a ON ll.child_languoid_id = a.ancestor_id
                WHERE a.depth < 12
            )
            SELECT a.start_id, a.ancestor_id as family_id, a.next_down AS genus_id
            FROM ancestors a
            LEFT JOIN languoids_languoids possible_parent ON possible_parent.child_languoid_id = a.ancestor_id
            WHERE possible_parent.child_languoid_id IS NULL
            ';

            $rows = DB::select($sql, [$culture->languoid->id]);

            foreach ($rows as $row) {
                $start = (int) $row->start_id;
                $genus = isset($row->genus_id) ? (int) $row->genus_id : null;
                $family = isset($row->family_id) ? (int) $row->family_id : null;

                if ($genus !== null) {
                    $startGenusMap[$start][] = $genus;
                }
            }

            // Deduplicate genus ids per start
            foreach ($startGenusMap as $sid => $ids) {
                $startGenusMap[$sid] = array_values(array_unique($ids));
            }

            $languoidInfo = [
                'name' => $culture->languoid->name,
                'type' => $culture->languoid->type?->value,
                'source' => $this->serializeLanguoidSource($culture->languoid->source),
            ];

            if ($culture->languoid->type == LanguoidType::Dialect) {
                $parent = $culture->languoid->parents()->with('source')->first();

                $languoidInfo['parent'] = [
                    'name' => $parent->name,
                    'type' => $parent->type?->value,
                    'source' => $this->serializeLanguoidSource($parent->source),
                ];
            }

            if ($culture->languoid->type && in_array($culture->languoid->type->value, ['lect', 'dialect'])) {
                if ($culture->languoid->family_languoid_id) {
                    $languoidInfo['family'] = $this->serializeFamilyLanguoid($culture->languoid->family);
                }
                if ($culture->languoid->genus_languoid_id) {
                    $languoidInfo['genus'] = $this->serializeGenusLanguoid($culture->languoid->genus);
                }
            }

            if ($culture->languoid->type == LanguoidType::Creole) {
                $parents = $culture->languoid->parents()->with('source', 'family.representation', 'genus')->orderBy('name')->get()->map(function ($parent) {
                    $parentLanguoidInfo = [
                        'name' => $parent->name,
                        'type' => $parent->type?->value,
                        'source' => $this->serializeLanguoidSource($parent->source),
                    ];

                    if ($parent->family_languoid_id) {
                        $parentLanguoidInfo['family'] = $this->serializeFamilyLanguoid($parent->family);
                    }
                    if ($parent->genus_languoid_id) {
                        $parentLanguoidInfo['genus'] = $this->serializeGenusLanguoid($parent->genus);
                    }

                    if ($parent->type == LanguoidType::Dialect) {
                        $grandParent = $parent->parents()->with('source')->first();

                        $parentLanguoidInfo['parent'] = [
                            'name' => $grandParent->name,
                            'type' => $grandParent->type?->value,
                            'source' => $this->serializeLanguoidSource($grandParent->source),
                        ];
                    }

                    return $parentLanguoidInfo;
                })->all();

                $languoidInfo['parents'] = $parents;
            }
        }

        $result = [
            'slug' => $countrySlug,
            'area' => $culture->area,
            'population' => $culture->population,
            'stateType' => $culture->stateType,
            ...$territory,
            'languoid' => $languoidInfo,
            'script' => $culture->script->toArray(),
        ];
        //dump($result);

        return $result;
    }

    private function getCreoleDistributionOfFamily(Languoid $family): array
    {
        $creoles = Languoid::where('type', LanguoidType::Creole->value)
            ->with('parents')
            ->get()
            ->filter(fn ($creole) => $creole->parents->some(fn ($parentLanguoid) => $parentLanguoid->family_languoid_id == $family->id));
        //dump($creoles[0]->parents[0]->family_languoid_id);

        $continents = collect();
        $regions = collect();
        $areas = collect();
        $countries = collect();

        foreach ($creoles as $creole) {
            $cultures = $creole->cultures()->get();
            $this->loadStateRelationships($cultures);

            foreach ($cultures as $culture) {
                switch ($culture->state_type) {
                    case 'unitary_state':
                        $this->addStateDistribution($culture->state, $continents, $regions, $areas, $countries);
                        break;
                    case 'federated_state':
                        $this->addFederatedStateDistribution($culture->state, $continents, $regions, $areas, $countries);
                        break;
                    case 'dependency':
                        $this->addDependencyDistribution($culture->state, $continents, $regions, $areas, $countries);
                        break;
                }
            }
        }

        return [
            'continents' => $continents->unique('id')->values()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->all(),
            'regions' => $regions->unique('id')->values()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->all(),
            'areas' => $areas->unique('id')->values()->map(fn ($a) => ['id' => $a->id, 'name' => $a->name])->all(),
            'countries' => $countries->unique('id')->values()->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name' => $c->name])->all(),
        ];
    }

    private function getDistributionOfLanguoids(Collection $languoids): array
    {
        $continents = collect();
        $regions = collect();
        $areas = collect();
        $countries = collect();

        foreach ($languoids as $languoid) {
            $cultures = $languoid->cultures()->get();
            $this->loadStateRelationships($cultures);

            foreach ($cultures as $culture) {
                switch ($culture->state_type) {
                    case 'unitary_state':
                        $this->addStateDistribution($culture->state, $continents, $regions, $areas, $countries);
                        break;
                    case 'federated_state':
                        $this->addFederatedStateDistribution($culture->state, $continents, $regions, $areas, $countries);
                        break;
                    case 'dependency':
                        $this->addDependencyDistribution($culture->state, $continents, $regions, $areas, $countries);
                        break;
                }
            }
        }

        return [
            'continents' => $continents->unique('id')->values()->map(fn ($c) => ['id' => $c->id, 'name' => $this->serializeTerritoryName($c->name)])->all(),
            'regions' => $regions->unique('id')->values()->map(fn ($r) => ['id' => $r->id, 'name' => $this->serializeTerritoryName($r->name)])->all(),
            'areas' => $areas->unique('id')->values()->map(fn ($a) => ['id' => $a->id, 'name' => $this->serializeTerritoryName($a->name)])->all(),
            'countries' => $countries->unique('id')->values()->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name' => $this->serializeTerritoryName($c->name)])->all(),
        ];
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
                    ->leftJoin('territory_flags as federated_state_flags', fn (JoinClause $join) => $join->on('federated_state_flags.territory_id', '=', 'federated_states.id')->on('federated_state_flags.territory_type', '=', DB::raw('\'federated_state\'')))
                    ->leftJoin('territory_flags as dependency_flags', fn (JoinClause $join) => $join->on('dependency_flags.territory_id', '=', 'dependencies.id')->on('dependency_flags.territory_type', '=', DB::raw('\'dependency\'')))
                    ->whereIn('cultures.state_type', ['unitary_state', 'federated_state', 'dependency'])
                    ->select('cultures.id', DB::raw('coalesce(unitary_state_flags.shape, federated_state_flags.shape, dependency_flags.shape) as shape'), 'federal_states.id as federal_state_id')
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
                    ->join('continents', fn (JoinClause $join) => $join->on('continents.id', '=', 'regions.continent_id'))
                    ->join('territory_names as continent_names', fn (JoinClause $join) => $join->on('continent_names.territory_id', '=', 'continents.id')->on('continent_names.territory_type', '=', DB::raw('\'continent\'')))
                    ->join('landmasses', fn (JoinClause $join) => $join->on('landmasses.id', '=', 'continents.landmass_id'))
                    ->join('territory_names as landmass_names', fn (JoinClause $join) => $join->on('landmass_names.territory_id', '=', 'landmasses.id')->on('landmass_names.territory_type', '=', DB::raw('\'landmass\'')))
                    ->leftJoin('territory_representations', fn (JoinClause $join) => $join->on('territory_representations.territory_id', '=', 'regions.id')->on('territory_representations.territory_type', '=', DB::raw('\'region\'')))
                    ->select('regions.id', 'regions.slug', 'territory_names.name', 'continent_names.name as continent_name', 'landmass_names.name as landmass_name', 'territory_representations.color')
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
                    'continentName' => $region->continent_name,
                    'landmassName' => $region->landmass_name,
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
            case 'religions':
                $religions = DB::table('religions')
                    ->select('religions.id', 'religions.slug', 'religions.name')
                    ->get()
                    ->keyBy('id');
                $subGroups = DB::table('sects')
                    ->select('sects.id', 'sects.slug', 'sects.name', 'sects.religion_id')
                    ->get()
                    ->groupBy('religion_id');
                $groups = $religions->map(fn ($religion) => [
                    'id' => $religion->id,
                    'slug' => $religion->slug,
                    'name' => $religion->name,
                    'color' => Str::substr(md5($religion->name), 0, 6),
                    'subGroups' => ($subGroups->get($religion->id) ?? [])->map(fn ($subGroup) => [
                        'id' => $subGroup->id,
                        'slug' => $subGroup->slug,
                        'name' => $subGroup->name,
                    ])->values()->all(),
                ]);

                $territories = DB::table('cultures')
                    ->leftJoin('epidoxies', 'cultures.epidoxy_id', '=', 'epidoxies.id')
                    ->select('cultures.id', 'cultures.slug', 'cultures.sect_id', 'epidoxies.name as epidoxy_name')
                    ->get();

                $cultures = $territories->map(fn ($territory) => [
                    'id' => $territory->id,
                    'slug' => $territory->slug,
                    'subGroups' => $territory->sect_id ? [$territory->sect_id] : [],
                    'epidoxy' => $territory->epidoxy_name,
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

    private function loadStateRelationships(Collection $cultures): void
    {
        $unitaryStateIds = [];
        $federatedStateIds = [];
        $dependencyIds = [];

        foreach ($cultures as $culture) {
            switch ($culture->state_type) {
                case 'unitary_state':
                    $unitaryStateIds[] = $culture->state_id;
                    break;
                case 'federated_state':
                    $federatedStateIds[] = $culture->state_id;
                    break;
                case 'dependency':
                    $dependencyIds[] = $culture->state_id;
                    break;
            }
        }

        $unitaryStates = UnitaryState::whereIn('id', $unitaryStateIds)->with('name', 'country.region.name', 'country.region.continent.name', 'country.area.name')->get()->keyBy('id');
        $federatedStates = FederatedState::whereIn('id', $federatedStateIds)->with('name', 'federalState.name', 'federalState.country.region.name', 'federalState.country.region.continent.name', 'federalState.country.area.name')->get()->keyBy('id');
        $dependencies = Dependency::whereIn('id', $dependencyIds)->with('region.name', 'area.name', 'country.state.name')->get()->keyBy('id');

        foreach ($cultures as $culture) {
            switch ($culture->state_type) {
                case 'unitary_state':
                    $culture->setRelation('state', $unitaryStates->get($culture->state_id));
                    break;
                case 'federated_state':
                    $culture->setRelation('state', $federatedStates->get($culture->state_id));
                    break;
                case 'dependency':
                    $culture->setRelation('state', $dependencies->get($culture->state_id));
                    break;
            }
        }
    }

    private function serializeFamilyLanguoid(Languoid $family): array
    {
        //$familyMembers = $family->familyMembers()->with('cultures')->get();

        //$distribution = $this->getDistributionOfLanguoids($familyMembers);
        //$creoleDistribution = $this->getCreoleDistributionOfFamily($family);

        return [
            'id' => $family->id,
            'name' => $family->name,
            'narrative' => $family->representation?->narrative,
            //'distribution' => $distribution,
            //'creoleDistribution' => $creoleDistribution,
        ];
    }

    private function serializeGenusLanguoid(Languoid $genus): array
    {
        return [
            'id' => $genus->id,
            'name' => $genus->name,
        ];
    }

    private function serializeGeoScheme(Area $area, Region $region): array
    {
        return [
            'area' => [
                'name' => $this->serializeTerritoryName($area->name),
            ],
            'quarter' => $area->quarter ? [
                'name' => $this->serializeTerritoryName($area->quarter->name),
            ] : [],
            'region' => [
                'name' => $this->serializeTerritoryName($region->name),
            ],
            'continent' => [
                'name' => $this->serializeTerritoryName($region->continent->name),
            ],
            'landmass' => [
                'name' => $this->serializeTerritoryName($region->continent->landmass->name),
            ],
        ];
    }

    private function serializeLanguoidSource(?LanguoidSource $languoidSource): array
    {
        return $languoidSource ? array_merge($languoidSource->only('name', 'notes', 'glottologCode', 'isoCode'), [
            'status' => $languoidSource->status->value,
        ]) : [];
    }

    private function serializeParentLanguoid(Languoid $parent): array
    {
        $result = [
            'id' => $parent->id,
            'name' => $parent->name,
            'type' => $parent->type?->value,
            'source' => $this->serializeLanguoidSource($parent->source),
        ];

        if ($parent->family_languoid_id) {
            $result['family'] = $this->serializeFamilyLanguoid($parent->family);
        }
        if ($parent->genus_languoid_id) {
            $result['genus'] = $this->serializeGenusLanguoid($parent->genus);
        }

        return $result;
    }

    private function serializeTerritoryName(TerritoryName|TerritoryOfficialName $territoryName): array
    {
        return [
            'name' => $territoryName->name,
            'grammaticalNumber' => $territoryName->grammaticalNumber->value,
        ];
    }
}
