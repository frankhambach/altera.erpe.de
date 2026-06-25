<?php

namespace App\Console\Commands;

use App\Console\Models\MultiLanguoid;
use App\Console\Models\MultiLanguoidSource;
use App\Enums\FederatedStateType;
use App\Models\Dependency;
use App\Models\FederatedState;
use App\Models\Languoid;
use App\Models\LanguoidSource;
use App\Models\TerritoryName;
use App\Models\UnitaryState;
use Illuminate\Console\Command;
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
        //$this->writeLanguoids();

        return Command::SUCCESS;
    }

    private function addOrUpdateMultiLanguoid(Collection|string $names, array $languoidSourceValues = []): MultiLanguoid
    {
        if ($names instanceof Collection) {
            $name = $names->first();
        } else {
            $name = $names;
        }

        $languoidExists = $this->languoids->has($name);
        if (! $languoidExists) {
            $this->languoids[$name] = new MultiLanguoid(['name' => $name]);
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
            foreach ($languoidSourceValues['children'] as $childLanguoid) {
                $languoid->sources()[$key]->children()->push($childLanguoid);
                $childLanguoid->parents()->push($languoid);
            }
        }

        if (Arr::has($languoidSourceValues, 'cultures')) {
            foreach ($languoidSourceValues['cultures'] as $culture) {
                $languoid->sources()[$key]->cultures()->push($culture);
            }
        }

        if ($names instanceof Collection) {
            if ($languoidExists) {
                $this->checkAncestorEquality($languoid, $names, "While checking ancestors of $languoid->name");
            } else {
                if ($names->count() > 1) {
                    $this->addOrUpdateMultiLanguoid($names->skip(1), ['children' => [$languoid]]);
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

    private function consolidateLanguoids(Collection $multiLanguoids, Languoid $parentLanguoid = null): void
    {
        foreach ($multiLanguoids as $multiLanguoid) {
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

                    $languoid = $this->createLanguoid($multiLanguoid->name, $multiLanguoidSource);

                    if ($parentLanguoid) {
                        $languoid->parents()->attach($parentLanguoid);
                    }

                    $multiLanguoid->languoid = $languoid;
                    $this->consolidateLanguoids($multiLanguoidSource->children()->sortBy('name'), $languoid);
                } else {
                    $languoid = $this->createLanguoid($multiLanguoid->name);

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
                            $childLanguoid = $this->createLanguoid($name, $source);
                            $childLanguoid->parents()->attach($languoid);
                            $this->consolidateLanguoids($source->children(), $childLanguoid);
                        }
                    }
                }
            }
        }
    }

    private function createLanguoid(string $name, MultiLanguoidSource $multiLanguoidSource = null): Languoid
    {
        $languoid = Languoid::create(['slug' => Str::slug($name), 'name' => $name]);
        if ($multiLanguoidSource && $multiLanguoidSource->glottologCode) {
            $languoid->source()->create($multiLanguoidSource->toArray());

            foreach ($multiLanguoidSource->cultures() as $culture) {
                $culture->languoidId = $languoid->id;
                $culture->save();
            }
        }

        return $languoid;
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

    private function readCreoleLanguoids(Spreadsheet $spreadsheet, string $sheetName): void
    {
        $creoleSheet = $spreadsheet->getSheetByName($sheetName);
        $maxRowIndex = $creoleSheet->getHighestRow();
        for ($rowIndex = 3; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $creoleName = trim($creoleSheet->getCell([1, $rowIndex])->getValue(), " \n\r\t\v\x00 ");
            $name = trim($creoleSheet->getCell([2, $rowIndex])->getValue(), " \n\r\t\v\x00 ");
            if ($creoleName && $name) {
                $creoleLanguoid = $this->addOrUpdateMultiLanguoid($creoleName);
                $this->addOrUpdateMultiLanguoid(
                    $this->getAncestorNames($creoleSheet, 3, 15, $rowIndex)->prepend($name),
                    [
                        'name' => trim($creoleSheet->getCell([16, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'notes' => trim($creoleSheet->getCell([20, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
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
                $this->addOrUpdateMultiLanguoid(
                    $familyName == 'Argot' || $familyName == 'Creole' ? $name : $this->getAncestorNames($languoidSheet, 18, 30, $rowIndex)->prepend($name),
                    [
                        'name' => trim($languoidSheet->getCell([31, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'notes' => trim($languoidSheet->getCell([35, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'glottologCode' => trim($languoidSheet->getCell([33, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'isoCode' => trim($languoidSheet->getCell([32, $rowIndex])->getValue(), " \n\r\t\v\x00 "),
                        'children' => [],
                        'cultures' => $territoryName ? [$territoryName->territory->culture] : [],
                    ]
                );
            }
        }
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
