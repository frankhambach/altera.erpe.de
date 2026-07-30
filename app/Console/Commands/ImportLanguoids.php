<?php

namespace App\Console\Commands;

use App\Console\Models\MultiLanguoid;
use App\Console\Models\MultiLanguoidSource;
use App\Enums\FederatedStateType;
use App\Enums\LanguoidType;
use App\Models\Dependency;
use App\Models\FederatedState;
use App\Models\Languoid;
use App\Models\LanguoidSource;
use App\Models\Region;
use App\Models\TerritoryName;
use App\Models\UnitaryState;
use Illuminate\Console\Command;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ImportLanguoids extends Command
{
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:languoids {spreadsheet} {--dialects=}';

    private Collection $dialectLanguoids;

    private Collection $languoids;

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->languoids = new Collection();
        $this->dialectLanguoids = new Collection();

        $this->resetTable(LanguoidSource::class);
        $this->resetTable(Languoid::class);

        $reader = new Xlsx();
        $fileName = $this->argument('spreadsheet');
        $spreadsheet = $reader->load($fileName);

        if ($this->option('dialects')) {
            $this->readDialectLanguoids($this->option('dialects'));
        }

        $this->readCreoleLanguoids($spreadsheet, 'CreoleRef');
        $this->readCreoleLanguoids($spreadsheet, 'ArgotRef');
        $this->readLanguoids($spreadsheet);
        $this->consolidateLanguoids($this->languoids->where(fn ($languoid) => $languoid->parents()->count() == 0)->sortBy('name'));
        $this->readFamilyLanguoids($spreadsheet);
        $this->populateFamilyAndGenusRelationships();
        $this->populateLanguoidFamilyNarratives();
        //$this->writeLanguoids();

        return Command::SUCCESS;
    }

    private function addOrUpdateMultiLanguoid(Collection|string $names, LanguoidType $type, array $languoidSourceValues = []): MultiLanguoid
    {
        if ($names instanceof Collection) {
            $name = $names->first();
        } else {
            $name = $names;
        }

        //$this->info('Adding MultiLanguoid '.$name);
        if ($type == LanguoidType::Branch && $names instanceof Collection) {
            switch ($names->count()) {
                case 1:
                    $type = LanguoidType::Family;
                    break;
                case 2:
                    $type = LanguoidType::Genus;
                    break;
            }
        }

        $languoidExists = $this->languoids->has($name);
        if (! $languoidExists) {
            $this->languoids[$name] = new MultiLanguoid(['name' => $name, 'type' => $type]);
        }

        $languoid = $this->languoids[$name];

        if (Arr::has($languoidSourceValues, 'glottologCode')) {
            if (! preg_match('/^[a-z]{4}[0-9]{4}$/', $languoidSourceValues['glottologCode'])) {
                $this->warn("Invalid Glottolog code {$languoidSourceValues['glottologCode']} for $name ({$languoidSourceValues['name']})");
            }

            //$sameGlottologLanguoid = $languoid->sources()->first(fn ($source) => $source->glottologCode == $languoidSourceValues['glottologCode'] && $source->notes != $languoidSourceValues['notes']);
            //if ($sameGlottologLanguoid) {
            //    $this->warn("For languoid $name there is a source with the same Glottolog code $sameGlottologLanguoid->glottologCode but different notes $sameGlottologLanguoid->notes vs. {$languoidSourceValues['notes']}");
            //}
        }

        $key = $this->getMultilanguoidSourceKey($languoidSourceValues);
        if (! $languoid->sources()->has($key)) {
            $languoid->sources()[$key] = new MultiLanguoidSource($languoidSourceValues);
        }

        if (Arr::has($languoidSourceValues, 'children')) {
            //$this->info('Children:');
            //$this->info(Arr::join(Arr::map($languoidSourceValues['children'], fn ($child) => '    '.$child->name), "\n"));
            foreach ($languoidSourceValues['children'] as $childLanguoid) {
                $languoid->sources()[$key]->children()->push($childLanguoid);
                $childLanguoid->parents()->push($languoid);
            }
        }

        if (Arr::has($languoidSourceValues, 'cultures')) {
            //$this->info('Cultures:');
            //$this->info(Arr::join(Arr::map($languoidSourceValues['cultures'], fn ($culture) => '    '.$culture->slug), "\n"));
            foreach ($languoidSourceValues['cultures'] as $culture) {
                $languoid->sources()[$key]->cultures()->push($culture);
            }
        }

        if ($names instanceof Collection) {
            if ($languoidExists) {
                $this->checkAncestorEquality($languoid, $names, "While checking ancestors of $languoid->name");
            } else {
                if ($names->count() > 1) {
                    $this->addOrUpdateMultiLanguoid($names->skip(1), LanguoidType::Branch, ['children' => [$languoid]]);
                }
            }
        }

        return $languoid;
    }

    private function checkAncestorEquality(MultiLanguoid $languoid, Collection $ancestorNames, string $context): void
    {
        $ancestorName = $ancestorNames->first();
        if ($languoid->name != $ancestorName) {
            $this->warn("$context: Existing languoid name $languoid->name does not match the languoid name $ancestorName");

            return;
        }

        if ($languoid->parents()->count() > 1) {
            $this->warn("$context: Existing languoid $languoid->name has multiple parents");

            return;
        }

        if ($languoid->parents()->count() == 0 && $ancestorNames->count() > 1) {
            $this->warn("$context: Existing languoid $languoid->name does not have a parent languoid");

            return;
        }

        if ($languoid->parents()->count() > 0 && $ancestorNames->count() == 1) {
            $this->warn("$context: Existing languoid $languoid->name has parent languoids");

            return;
        }

        if ($languoid->parents()->count() > 0 && $ancestorNames->count() > 0) {
            $this->checkAncestorEquality($languoid->parents()->first(), $ancestorNames->skip(1), $context);
        }
    }

    private function conjugate(string $grammaticalNumber, string $none, string $singular, string $plural): string
    {
        return match ($grammaticalNumber) {
            'none' => $none,
            'singular' => $singular,
            'plural' => $plural,
            default => '',
        };
    }

    private function consolidateLanguoids(Collection $multiLanguoids, Languoid $parentLanguoid = null): void
    {
        foreach ($multiLanguoids as $multiLanguoid) {
            /*$this->info("Consolidating $multiLanguoid->name\n".$multiLanguoid->sources()->map(function (MultiLanguoidSource $multiLanguoidSource) {
                return '    '.$multiLanguoidSource->glottologCode.' ('.$multiLanguoidSource->notes.') of '.$multiLanguoidSource->cultures()->map(fn ($culture) => $culture->slug)->join(', ');
            })->join("\n"));*/
            if ($multiLanguoid->languoid) {
                if ($parentLanguoid) {
                    $multiLanguoid->languoid->parents()->attach($parentLanguoid);
                }
            } else {
                $anonymousSource = $multiLanguoid->sources()->get('');
                if ($anonymousSource && $multiLanguoid->sources()->count() == 2) {
                    $otherSource = $multiLanguoid->sources()->first(fn ($source) => $source != $anonymousSource);
                    $this->mergeMultilanguoidSources($multiLanguoid, $otherSource, $anonymousSource);
                }

                foreach ($multiLanguoid->sources()->groupBy(fn ($source) => $source->glottologCode) as $sources) {
                    $semiAnonymousSource = $sources->first(fn ($source) => ! $source->notes);
                    if ($semiAnonymousSource && $sources->count() == 2) {
                        $otherSource = $sources->first(fn ($source) => $source != $semiAnonymousSource);
                        $this->mergeMultilanguoidSources($multiLanguoid, $otherSource, $semiAnonymousSource);
                    }
                }

                if ($multiLanguoid->sources()->count() == 1) {
                    $multiLanguoidSource = $multiLanguoid->sources()->first();

                    $languoid = $this->createLanguoid($multiLanguoid->name, $multiLanguoid->type, $multiLanguoidSource);

                    if ($parentLanguoid) {
                        $languoid->parents()->attach($parentLanguoid);
                    }

                    $multiLanguoid->languoid = $languoid;
                    $this->consolidateLanguoids($multiLanguoidSource->children()->sortBy('name'), $languoid);
                } else {
                    $languoid = $this->createLanguoid($multiLanguoid->name, $multiLanguoid->type);

                    if ($parentLanguoid) {
                        $languoid->parents()->attach($parentLanguoid);
                    }

                    $multiLanguoid->languoid = $languoid;

                    foreach ($multiLanguoid->sources() as $source) {
                        $name = '';
                        $dialectLanguoid = $this->dialectLanguoids->first(fn ($dialectLanguoid) => $dialectLanguoid->sources()->first()->name === $source->name && $dialectLanguoid->sources()->first()->notes === $source->notes && $dialectLanguoid->sources()->first()->glottologCode === $source->glottologCode);
                        if ($dialectLanguoid) {
                            //$this->info("Found predefined dialect name $dialectLanguoid->name");
                            $name = $dialectLanguoid->name;
                        } else {
                            //$this->info("Deriving dialect name for $multiLanguoid->name ($source->glottologCode : $source->notes)");
                            $territory = null;
                            if ($source->cultures()->count() == 1) {
                                $territory = $source->cultures()->first()->state;
                            } else {
                                $independentCultures = $source->cultures()->where(fn ($culture) => ! ($culture->state instanceof Dependency));
                                if ($independentCultures->count() == 1) {
                                    $territory = $independentCultures->first()->state;
                                } else {
                                    // $nonCapitalCultures = $source->cultures()->where(fn ($culture) => ! ($culture->state instanceof FederatedState && $culture->state->type == FederatedStateType::Archidistrict));
                                }
                            }

                            if ($territory) {
                                if ($territory instanceof FederatedState && $territory->type == FederatedStateType::Archidistrict) {
                                    $territory = $territory->federalState;
                                }

                                if ($territory->demonym) {
                                    if ($territory->demonym->adjective == $multiLanguoid->name) {
                                        if ($territory instanceof UnitaryState) {
                                            $areaName = $territory->country->area->name->name;
                                            if (Str::endsWith($areaName, 'ia')) {
                                                $name = "{$areaName}n $multiLanguoid->name";
                                            }
                                        }
                                    } else {
                                        $name = "{$territory->demonym->adjective} $multiLanguoid->name";
                                    }
                                } else {
                                    $name = $territory->name->name.' '.$multiLanguoid->name;
                                }
                            } else {
                                // TODO: for now until we have usable dialect names
                                // $name = $multiLanguoid->name;
                            }
                        }

                        if (! $name) {
                            $this->warn("Could not determine name for dialect $source->name ($source->glottologCode: $source->notes)");
                        }

                        //$this->info("{$source->children()->map(fn ($childLanguoid) => $childLanguoid->name)->join(', ')};$multiLanguoid->name;$name;{$source->cultures()->map(fn ($culture) => $culture->state->name->name)->join(', ')};$source->name;$source->isoCode;$source->glottologCode;$source->notes");
                        if ($name) {
                            //$this->info("Determined dialect name $name");
                            $childLanguoid = $this->createLanguoid($name, LanguoidType::Dialect, $source);
                            $childLanguoid->parents()->attach($languoid);
                            $this->consolidateLanguoids($source->children(), $childLanguoid);
                        }
                    }
                }
            }

            if ($parentLanguoid && $parentLanguoid->source && $multiLanguoid->languoid && $multiLanguoid->languoid->source && $multiLanguoid->languoid->source->glottologCode == $parentLanguoid->source->glottologCode) {
                $multiLanguoid->languoid->source->isoCode = null;
                $multiLanguoid->languoid->source->glottologCode = null;
                $multiLanguoid->languoid->source->save();
            }
        }
    }

    private function createLanguoid(string $name, LanguoidType $type, MultiLanguoidSource $multiLanguoidSource = null): Languoid
    {
        $languoid = Languoid::create(['slug' => Str::slug($name), 'name' => $name, 'type' => $type]);
        if ($multiLanguoidSource && $multiLanguoidSource->glottologCode) {
            $languoid->source()->create($multiLanguoidSource->toArray());

            foreach ($multiLanguoidSource->cultures() as $culture) {
                $culture->languoidId = $languoid->id;
                $culture->save();
            }
        }

        return $languoid;
    }

    private function formatList(array $items): string
    {
        $items = array_values($items);
        if (count($items) === 1) {
            return $items[0];
        }

        if (count($items) === 2) {
            return "{$items[0]} and {$items[1]}";
        }

        $lastItem = array_pop($items);

        return implode(', ', $items).", and {$lastItem}";
    }

    private function getAncestorNames(Worksheet $sheet, int $start, int $end, int $rowIndex): Collection
    {
        return collect(range($start, $end))->map(fn ($index) => trim($sheet->getCell([$index, $rowIndex])->getValue(), " \n\r\t\v\x00 "))->takeWhile(fn ($ancestorName) => $ancestorName && $ancestorName != 'N/A')->reverse();
    }

    private function getMultilanguoidSourceKey(array|MultiLanguoidSource $source): string
    {
        if ($source instanceof MultiLanguoidSource) {
            return $source->glottologCode ? $source->glottologCode.':'.$source->notes : '';
        } else {
            return Arr::has($source, 'glottologCode') ? $source['glottologCode'].':'.$source['notes'] : '';
        }
    }

    private function getNarrative(LanguoidType $languoidType, Languoid $familyLanguoid, $territoryCountPerContinent): string
    {
        if ($languoidType == LanguoidType::Creole) {
            $territories = DB::table('languoids as creole_languoids')
                ->leftJoin('languoids_languoids', fn (JoinClause $join) => $join->on('languoids_languoids.child_languoid_id', '=', 'creole_languoids.id'))
                ->leftJoin('languoids', fn (JoinClause $join) => $join->on('languoids_languoids.parent_languoid_id', '=', 'languoids.id'))
                ->leftJoin('cultures', 'languoids_languoids.child_languoid_id', '=', 'cultures.languoid_id')
                ->leftJoin('territory_names as state_names', fn (JoinClause $join) => $join->on('state_names.territory_id', '=', 'cultures.state_id')->on('state_names.territory_type', '=', 'cultures.state_type'))
                ->leftJoin('unitary_states', fn (JoinClause $join) => $join->on('unitary_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'unitary_state\'')))
                ->leftJoin('countries as unitary_state_countries', fn (JoinClause $join) => $join->on('unitary_state_countries.state_id', '=', 'unitary_states.id')->on('unitary_state_countries.state_type', '=', DB::raw('\'unitary_state\'')))
                ->leftJoin('federated_states', fn (JoinClause $join) => $join->on('federated_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'federated_state\'')))
                ->leftJoin('federal_states', fn (JoinClause $join) => $join->on('federal_states.id', '=', 'federated_states.federal_state_id'))
                ->leftJoin('countries as federal_state_countries', fn (JoinClause $join) => $join->on('federal_state_countries.state_id', '=', 'federal_states.id')->on('federal_state_countries.state_type', '=', DB::raw('\'federal_state\'')))
                ->leftJoin('dependencies', fn (JoinClause $join) => $join->on('dependencies.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'dependency\'')))
                ->leftJoin('regions', fn (JoinClause $join) => $join->on('regions.id', '=', DB::raw('coalesce(dependencies.region_id, unitary_state_countries.region_id, federal_state_countries.region_id)')))
                ->leftJoin('territory_names as region_names', fn (JoinClause $join) => $join->on('region_names.territory_id', '=', 'regions.id')->on('region_names.territory_type', '=', DB::raw('\'region\'')))
                ->leftJoin('continents', fn (JoinClause $join) => $join->on('continents.id', '=', 'regions.continent_id'))
                ->leftJoin('territory_names as continent_names', fn (JoinClause $join) => $join->on('continent_names.territory_id', '=', 'continents.id')->on('continent_names.territory_type', '=', DB::raw('\'continent\'')))
                ->whereIn('cultures.state_type', ['unitary_state', 'federated_state', 'dependency'])
                ->where('languoids.family_languoid_id', '=', $familyLanguoid->id)
                ->where('creole_languoids.type', '=', 'creole')
                ->select('languoids.name as languoid_name',
                    DB::raw('coalesce(dependencies.slug, unitary_states.slug, federated_states.slug) as state_slug'),
                    'state_names.name as state_name', 'state_names.grammatical_number as state_grammatical_number',
                    'regions.slug as region_slug', 'region_names.name as region_name', 'region_names.grammatical_number as region_grammatical_number',
                    'continents.slug as continent_slug', 'continent_names.name as continent_name', 'continent_names.grammatical_number as continent_grammatical_number')
                ->get();
        } else {
            $territories = DB::table('languoids')
                ->leftJoin('cultures', 'languoids.id', '=', 'cultures.languoid_id')
                ->leftJoin('territory_names as state_names', fn (JoinClause $join) => $join->on('state_names.territory_id', '=', 'cultures.state_id')->on('state_names.territory_type', '=', 'cultures.state_type'))
                ->leftJoin('unitary_states', fn (JoinClause $join) => $join->on('unitary_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'unitary_state\'')))
                ->leftJoin('countries as unitary_state_countries', fn (JoinClause $join) => $join->on('unitary_state_countries.state_id', '=', 'unitary_states.id')->on('unitary_state_countries.state_type', '=', DB::raw('\'unitary_state\'')))
                ->leftJoin('federated_states', fn (JoinClause $join) => $join->on('federated_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'federated_state\'')))
                ->leftJoin('federal_states', fn (JoinClause $join) => $join->on('federal_states.id', '=', 'federated_states.federal_state_id'))
                ->leftJoin('countries as federal_state_countries', fn (JoinClause $join) => $join->on('federal_state_countries.state_id', '=', 'federal_states.id')->on('federal_state_countries.state_type', '=', DB::raw('\'federal_state\'')))
                ->leftJoin('dependencies', fn (JoinClause $join) => $join->on('dependencies.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'dependency\'')))
                ->leftJoin('regions', fn (JoinClause $join) => $join->on('regions.id', '=', DB::raw('coalesce(dependencies.region_id, unitary_state_countries.region_id, federal_state_countries.region_id)')))
                ->leftJoin('territory_names as region_names', fn (JoinClause $join) => $join->on('region_names.territory_id', '=', 'regions.id')->on('region_names.territory_type', '=', DB::raw('\'region\'')))
                ->leftJoin('continents', fn (JoinClause $join) => $join->on('continents.id', '=', 'regions.continent_id'))
                ->leftJoin('territory_names as continent_names', fn (JoinClause $join) => $join->on('continent_names.territory_id', '=', 'continents.id')->on('continent_names.territory_type', '=', DB::raw('\'continent\'')))
                ->whereIn('cultures.state_type', ['unitary_state', 'federated_state', 'dependency'])
                ->where('languoids.family_languoid_id', '=', $familyLanguoid->id)
                ->select('languoids.name as languoid_name',
                    DB::raw('coalesce(dependencies.slug, unitary_states.slug, federated_states.slug) as state_slug'),
                    'state_names.name as state_name', 'state_names.grammatical_number as state_grammatical_number',
                    'regions.slug as region_slug', 'region_names.name as region_name', 'region_names.grammatical_number as region_grammatical_number',
                    'continents.slug as continent_slug', 'continent_names.name as continent_name', 'continent_names.grammatical_number as continent_grammatical_number')
                ->get();
        }

        $continents = $territories->map(fn ($territory) => ['slug' => $territory->continent_slug, 'name' => $territory->continent_name, 'grammaticalNumber' => $territory->continent_grammatical_number])->groupBy('slug')->map(fn ($group) => ['count' => $group->count(), ...$group->first()])->sortBy('slug')->values();
        $regions = $territories->map(fn ($territory) => ['slug' => $territory->region_slug, 'name' => $territory->region_name, 'grammaticalNumber' => $territory->region_grammatical_number])->unique()->sortBy('slug')->values();
        $countries = $territories->map(fn ($territory) => ['slug' => $territory->state_slug, 'name' => $territory->state_name, 'grammaticalNumber' => $territory->state_grammatical_number])->unique()->sortBy('slug')->values();

        $narrative = '';
        $title = 'Languages of';
        if ($languoidType == LanguoidType::Creole) {
            $title = 'Creole languages influenced by';
        }

        if ($countries->count() > 0) {
            if ($countries->count() == 1) {
                $title = 'official language of';
                if ($languoidType == LanguoidType::Creole) {
                    $title = 'creole language influenced by';
                }

                $narrative = "{$territories->first()->languoid_name} is the only $title the {$familyLanguoid->name} family.";
            } elseif ($countries->count() <= 10) {
                $countryLinks = $countries->map(fn ($country) => $this->getTerritoryLink($country, 'country'))->toArray();
                $narrative = "$title the {$familyLanguoid->name} family can be found in {$this->formatList($countryLinks)}.";
            } else {
                $mainContinents = $continents->filter(fn ($continent) => 1. * $continent['count'] / $territoryCountPerContinent[$continent['slug']] ?? 0 > .2);
                if ($mainContinents->count() < $continents->count()) {
                    $mainContinentLinks = $mainContinents->map(fn ($continent) => $this->getTerritoryLink($continent, 'continent'))->toArray();
                    $narrative = "$title the {$familyLanguoid->name} family are concentrated mainly in {$this->formatList($mainContinentLinks)}";
                } elseif ($continents->count() == 1) {
                    $continentLinks = $continents->map(fn ($continent) => $this->getTerritoryLink($continent, 'continent'))->toArray();
                    $narrative = "$title the {$familyLanguoid->name} family can be found only in {$this->formatList($continentLinks)}";
                } else {
                    $continentLinks = $continents->map(fn ($continent) => $this->getTerritoryLink($continent, 'continent'))->toArray();
                    $narrative = "$title the {$familyLanguoid->name} family can be found in {$this->formatList($continentLinks)}";
                }

                if ($regions->count() <= 5) {
                    $regionText = $regions->count() == 1 ? 'region' : 'regions';
                    $narrative .= ", in the $regionText {$this->formatList($regions->map(fn ($region) => $this->getTerritoryLink($region, 'region'))->toArray())}.";
                } else {
                    $narrative .= '.';
                }
            }
        }

        return $narrative;
    }

    private function getTerritoryLink($territory, $territoryType): string
    {
        return "[{$this->conjugate($territory['grammaticalNumber'], '', 'the ', 'the ')}{$territory['name']}]($territoryType:{$territory['slug']})";
    }

    private function mergeMultilanguoidSources(MultiLanguoid $languoid, MultiLanguoidSource $source, MultiLanguoidSource|Collection $otherSources): void
    {
        if ($otherSources instanceof MultiLanguoidSource) {
            $collection = new Collection();
            $collection->push($otherSources);
            $otherSources = $collection;
        }

        foreach ($otherSources as $otherSource) {
            foreach ($otherSource->cultures() as $culture) {
                $source->cultures()->push($culture);
            }

            foreach ($otherSource->children() as $childLanguoid) {
                $source->children()->push($childLanguoid);
            }

            $languoid->sources()->forget($this->getMultilanguoidSourceKey($otherSource));
        }
    }

    private function normalizeCultureName(string $value): string
    {
        $value = Str::before($value, ' (');
        if (Str::startsWith($value, ['the ', 'The '])) {
            $value = Str::substr($value, 4);
        }

        return $value;
    }

    private function populateFamilyAndGenusRelationships(): void
    {
        // For each languoid determine unique family (root ancestor with no parents) and genus (the ancestor one level below the family)
        foreach (Languoid::all() as $languoid) {
            // default to nulls
            $familyId = null;
            $genusId = null;

            // if the languoid has no parents it's a family itself
            if ($languoid->parents()->count() == 0) {
                $languoid->family_languoid_id = null;
                $languoid->genus_languoid_id = null;
                $languoid->save();

                continue;
            }

            $current = $languoid;
            $path = [];
            $ambiguous = false;

            while (true) {
                $parents = $current->parents()->get();
                if ($parents->count() != 1) {
                    $ambiguous = true;
                    break;
                }

                $parent = $parents->first();
                $path[] = $parent;

                if ($parent->parents()->count() == 0) {
                    // found unique family root
                    break;
                }

                $current = $parent;
            }

            if ($ambiguous) {
                // leave family/genus null for ambiguous cases (creoles or multiple parentage)
                if ($languoid->family_languoid_id || $languoid->genus_languoid_id) {
                    $languoid->family_languoid_id = null;
                    $languoid->genus_languoid_id = null;
                    $languoid->save();
                }

                continue;
            }

            if (empty($path)) {
                continue;
            }

            $family = end($path);
            if ($family->parents()->count() != 0) {
                // did not reach top-level family
                continue;
            }

            $familyId = $family->id;
            if (count($path) >= 2) {
                $genus = $path[count($path) - 2];
                $genusId = $genus->id;
            }

            $languoid->family_languoid_id = $familyId;
            $languoid->genus_languoid_id = $genusId;
            $languoid->save();
        }
    }

    private function populateLanguoidFamilyNarratives(): void
    {
        /*$languoids = DB::table('languoids')
            ->leftJoin('languoid_representations', 'languoids.id', '=', 'languoid_representations.languoid_id')
            ->leftJoin('languoid_sources', 'languoids.id', '=', 'languoid_sources.languoid_id')
            ->select('languoids.id', 'languoids.slug', 'languoids.name', 'languoid_sources.iso_code', 'languoid_representations.color')
            ->get()
            ->keyBy('id');*/
        //$languoids = Languoid::with('representation')->get();
        //$relations = DB::table('languoids_languoids')->get();

        //$parentIds = $relations->groupBy('child_languoid_id')->map(fn ($group) => $group->pluck('parent_languoid_id'));
        //$childIds = $relations->groupBy('parent_languoid_id')->map(fn ($group) => $group->pluck('child_languoid_id'));

        $territoryCountPerContinent = Region::with('continent', 'countries', 'dependencies')->get()
            ->map(fn ($region) => ['slug' => $region->continent->slug, 'territoryCount' => $region->countries->count() + $region->dependencies->count()])
            ->groupBy('slug')
            ->map(fn ($continentGroup) => $continentGroup->sum('territoryCount'));

        foreach (Languoid::with('representation')->where('type', '=', 'family')->get() as $familyLanguoid) {
            //$nonCreoleLanguoids = $languoids->filter(fn ($languoid) => $languoid->family_languoid_id == $familyLanguoid->id);
            //$this->warn($nonCreoleLanguoids->count());
            //$creoleLanguoidIds = $nonCreoleLanguoids->flatMap(fn ($nonCreoleLanguoid) => $childIds->get($nonCreoleLanguoid->id) ?? []);
            //$creoleLanguoids = $languoids->filter(fn ($languoid) => $creoleLanguoidIds->contains($languoid->id));
            //$this->warn($familyLanguoid->name);

            $narrative = trim($this->getNarrative(LanguoidType::Lect, $familyLanguoid, $territoryCountPerContinent).' '.$this->getNarrative(LanguoidType::Creole, $familyLanguoid, $territoryCountPerContinent));
            //$this->warn($narrative);
            $familyLanguoid->representation()->update(['narrative' => $narrative]);
        }
    }

    private function readCreoleLanguoids(Spreadsheet $spreadsheet, string $sheetName): void
    {
        $creoleSheet = $spreadsheet->getSheetByName($sheetName);
        $maxRowIndex = $creoleSheet->getHighestRow();
        for ($rowIndex = 3; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $creoleName = trim($creoleSheet->getCell([1, $rowIndex])->getValue(), " \n\r\t\v\x00 ");
            $name = trim($creoleSheet->getCell([2, $rowIndex])->getValue(), " \n\r\t\v\x00 ");
            if ($creoleName && $name) {
                $creoleLanguoid = $this->addOrUpdateMultiLanguoid($creoleName, LanguoidType::Creole);
                $this->addOrUpdateMultiLanguoid(
                    $this->getAncestorNames($creoleSheet, 3, 15, $rowIndex)->prepend($name),
                    LanguoidType::Lect,
                    [
                        'name' => trim($creoleSheet->getCell([16, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'notes' => trim($creoleSheet->getCell([20, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'status' => $this->readStatus(trim($creoleSheet->getCell([19, $rowIndex])->getValue(), " \n\r\t\v\x00 ")),
                        'glottologCode' => trim($creoleSheet->getCell([18, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'isoCode' => trim($creoleSheet->getCell([17, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'children' => [$creoleLanguoid],
                    ]
                );
            }
        }
    }

    private function readDialectLanguoids(string $fileName)
    {
        $reader = new Xlsx();
        $spreadsheet = $reader->load($fileName);

        $dialectSheet = $spreadsheet->getSheet(0);
        $maxRowIndex = $dialectSheet->getHighestRow();
        for ($rowIndex = 2; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $dialectLanguoid = new MultiLanguoid(['name' => trim($dialectSheet->getCell([3, $rowIndex])->getValue(), " \n\r\t\v\x00 ")]);
            $dialectLanguoidSourceValues = [
                'name' => trim($dialectSheet->getCell([5, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                'notes' => trim($dialectSheet->getCell([8, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                'glottologCode' => trim($dialectSheet->getCell([7, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                'isoCode' => trim($dialectSheet->getCell([6, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
            ];
            $key = $this->getMultilanguoidSourceKey($dialectLanguoidSourceValues);
            $dialectLanguoid->sources()[$key] = new MultiLanguoidSource($dialectLanguoidSourceValues);
            $this->dialectLanguoids->add($dialectLanguoid);
        }
    }

    private function readFamilyLanguoids(Spreadsheet $spreadsheet): void
    {
        $familySheet = $spreadsheet->getSheetByName('Ecoglossica');
        $maxRowIndex = $familySheet->getHighestRow();
        for ($rowIndex = 2; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $familyName = trim($familySheet->getCell([1, $rowIndex])->getValue(), " \n\r\t\v\x00 ");
            $color = trim($familySheet->getCell([3, $rowIndex])->getValue(), " \n\r\t\v\x00 ");
            Languoid::where('name', $familyName)->first()?->representation()->create(['color' => hexdec($color)]);
        }
    }

    private function readLanguoids(Spreadsheet $spreadsheet)
    {
        $languoidSheet = $spreadsheet->getSheetByName('Gaia Polyglotta');
        $maxRowIndex = $languoidSheet->getHighestRow();
        for ($rowIndex = 4; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $name = trim($languoidSheet->getCell([5, $rowIndex])->getValue(), " \n\r\t\v\x00 ");
            if ($name && $name != 'N/A') {
                $cultureName = $this->normalizeCultureName($languoidSheet->getCell([9, $rowIndex])->getValue());
                $territoryName = null;
                if ($cultureName != 'N/A') {
                    $territoryName = TerritoryName::where('name', $cultureName)->whereIn('territory_type', ['unitary_state', 'federal_state', 'federated_state', 'dependency'])->first();
                    if ($territoryName && $this->languoids->contains(fn ($multiLanguoid) => $multiLanguoid->sources()->contains(fn ($multiLanguoidSource) => $multiLanguoidSource->cultures()->contains(fn ($culture) => $culture->state->name->name === $territoryName->name)))) {
                        $this->warn("Languoid for territory $territoryName->name already exists");

                        continue;
                    }

                    if (! $territoryName) {
                        $this->warn("Could not find a state or dependency named $cultureName");
                    }
                }

                $familyName = trim($languoidSheet->getCell([18, $rowIndex])->getValue(), " \n\r\t\v\x00 ");
                $isCreole = $familyName == 'Argot' || $familyName == 'Creole';

                $isoCode = trim($languoidSheet->getCell([32, $rowIndex])->getValue(), " \n\r\t\v\x00 ");
                if ($isoCode == 'xzz' || $isoCode == 'zxx') {
                    $isoCode = null;
                }

                $this->addOrUpdateMultiLanguoid(
                    $isCreole ? $name : $this->getAncestorNames($languoidSheet, 18, 30, $rowIndex)->prepend($name),
                    $isCreole ? LanguoidType::Creole : LanguoidType::Lect,
                    [
                        'name' => trim($languoidSheet->getCell([31, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'notes' => trim($languoidSheet->getCell([35, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'status' => $this->readStatus(trim($languoidSheet->getCell([34, $rowIndex])->getValue(), " \n\r\t\v\x00 ")),
                        'glottologCode' => trim($languoidSheet->getCell([33, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'isoCode' => $isoCode,
                        'children' => [],
                        'cultures' => $territoryName ? [$territoryName->territory->culture] : [],
                    ]
                );
            }
        }
    }

    private function readStatus(string $value): string
    {
        return match ($value) {
            'Safe' => 'safe',
            'Vulnerable' => 'vulnerable',
            'Endangered' => 'endangered',
            'Resurging' => 'resurging',
            'Revivable' => 'revivable',
            'Extinct' => 'extinct',
            default => 'unknown',
        };
    }

    private function resetTable($model)
    {
        $model::query()->delete();
        $tableName = with(new $model)->getTable();
        DB::statement("ALTER TABLE $tableName AUTO_INCREMENT = 1;");
    }

    private function writeLanguoid(MultiLanguoid $languoid, int $depth)
    {
        $this->info(Str::repeat(' ', $depth * 2).$languoid->name);
        foreach ($languoid->sources() as $languoidSource) {
            foreach ($languoidSource->children() as $childLanguoid) {
                $this->writeLanguoid($childLanguoid, $depth + 1);
            }
        }
    }

    private function writeLanguoids()
    {
        foreach ($this->languoids->where(fn ($languoid) => $languoid->parents()->count() == 0) as $languoid) {
            $this->writeLanguoid($languoid, 0);
        }
    }
}
