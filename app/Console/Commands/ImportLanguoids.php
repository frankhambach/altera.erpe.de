<?php

namespace App\Console\Commands;

use App\Console\Concerns\ResetsTables;
use App\Console\Models\LanguoidType;
use App\Console\Models\MultiLanguoid;
use App\Console\Models\MultiLanguoidSource;
use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\NameKind;
use App\Enums\NodeKind;
use App\Enums\NodeLevel;
use App\Enums\PolityKind;
use App\Models\Languoid;
use App\Models\LanguoidSource;
use App\Models\Polity;
use App\Support\Graph\NodeGraph;
use App\Support\Import\NameNormalizer;
use App\Support\Import\PolityDirectory;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Imports the languages graph and assigns each polity its language.
 *
 * The sheets list a language per polity with its ancestry, and the same
 * language under several Glottolog entries where its varieties differ. The
 * rows are first staged as `MultiLanguoid`s; consolidating them turns a
 * language with several entries into one node with a dialect per entry, and
 * names those dialects after the polities speaking them.
 */
class ImportLanguoids extends Command
{
    use ResetsTables;

    protected $description = 'Import the languages graph and each polity\'s language, replacing both';

    protected $signature = 'import:languoids {spreadsheet} {--dialects=}';

    private Collection $dialectLanguoids;

    private PolityDirectory $directory;

    /** @var Collection<string, MultiLanguoid> keyed by level and name */
    private Collection $languoids;

    /** @var array<int, LanguoidSource> node id => its Glottolog entry */
    private array $languoidSources = [];

    /** @var array<string, Languoid> slug => node, for the nodes created so far */
    private array $nodesBySlug = [];

    public function handle(): int
    {
        $this->languoids = new Collection();
        $this->dialectLanguoids = new Collection();
        $this->directory = new PolityDirectory();
        $this->languoidSources = [];
        $this->nodesBySlug = [];

        $this->purgeDimension(Dimension::Languages);

        $spreadsheet = (new Xlsx())->load($this->argument('spreadsheet'));

        if ($this->option('dialects')) {
            $this->readDialectLanguoids($this->option('dialects'));
        }

        $this->readCreoleLanguoids($spreadsheet, 'CreoleRef');
        $this->readCreoleLanguoids($spreadsheet, 'ArgotRef');
        $this->readLanguoids($spreadsheet);
        $this->mergeCodelessLanguagesIntoGroups();
        $this->consolidateLanguoids($this->languoids->where(fn ($languoid) => $languoid->parents()->count() == 0)->sortBy('name'));
        $this->readFamilyLanguoids($spreadsheet);

        (new NodeGraph())->rebuild(Dimension::Languages);
        $this->warnAboutIsolates();
        $this->populateLanguoidFamilyNarratives();

        return Command::SUCCESS;
    }

    private function addOrUpdateMultiLanguoid(Collection|string $names, LanguoidType $type, array $languoidSourceValues = []): MultiLanguoid
    {
        if ($names instanceof Collection) {
            $name = $names->first();
        } else {
            $name = $names;
        }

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

        // A group and a language may share a name; they are different
        // languoids and are staged apart.
        $stagingKey = $this->stagingKey($type->level(), $name);
        $languoidExists = $this->languoids->has($stagingKey);
        if (! $languoidExists) {
            $this->languoids[$stagingKey] = new MultiLanguoid(['name' => $name, 'type' => $type]);
        }

        $languoid = $this->languoids[$stagingKey];

        if (Arr::has($languoidSourceValues, 'glottologCode')) {
            if (! preg_match('/^[a-z]{4}[0-9]{4}$/', $languoidSourceValues['glottologCode'])) {
                $this->warn("Invalid Glottolog code {$languoidSourceValues['glottologCode']} for $name ({$languoidSourceValues['name']})");
            }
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

        if (Arr::has($languoidSourceValues, 'polities')) {
            foreach ($languoidSourceValues['polities'] as $polity) {
                $languoid->sources()[$key]->polities()->push($polity);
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
                            $name = $dialectLanguoid->name;
                        } else {
                            $name = $this->deriveDialectName($multiLanguoid->name, $source);
                        }

                        if (! $name) {
                            $this->warn("Could not determine name for dialect $source->name ($source->glottologCode: $source->notes)");
                        }

                        if ($name) {
                            $childLanguoid = $this->createLanguoid($name, LanguoidType::Dialect, $source);
                            $childLanguoid->parents()->attach($languoid);
                            $this->consolidateLanguoids($source->children(), $childLanguoid);
                        }
                    }
                }
            }

            // A languoid sharing its parent's Glottolog entry is not a
            // separate entry; keep the code on the parent only.
            $parentSource = $parentLanguoid ? $this->languoidSources[$parentLanguoid->id] ?? null : null;
            $ownSource = $multiLanguoid->languoid ? $this->languoidSources[$multiLanguoid->languoid->id] ?? null : null;
            if ($parentSource && $ownSource && $ownSource->glottologCode == $parentSource->glottologCode) {
                $ownSource->isoCode = null;
                $ownSource->glottologCode = null;
                $ownSource->save();
            }
        }
    }

    /**
     * Creates the node with its name and, if it has a Glottolog entry, that
     * entry and an assignment for every polity speaking it.
     *
     * A row without a Glottolog code names no language of the polity: such a
     * polity, like a largely untouched mandate where lects of several families
     * are spoken, has no main language and stays unassigned.
     */
    private function createLanguoid(string $name, LanguoidType $type, MultiLanguoidSource $multiLanguoidSource = null): Languoid
    {
        $languoid = Languoid::create(['slug' => $this->slugFor($name, $type->level()), 'level' => $type->level()]);
        $languoid->names()->create(['kind' => NameKind::Short, 'text' => $name]);
        $this->nodesBySlug[$languoid->slug] = $languoid;

        if (! $multiLanguoidSource?->glottologCode) {
            return $languoid;
        }

        $source = $languoid->source()->create(['name' => $multiLanguoidSource->name, 'notes' => $multiLanguoidSource->notes]);
        $this->languoidSources[$languoid->id] = $source->languoidSource()->create([
            'status' => $multiLanguoidSource->status,
            'glottologCode' => $multiLanguoidSource->glottologCode,
            'isoCode' => $multiLanguoidSource->isoCode,
        ]);

        foreach ($multiLanguoidSource->polities() as $polity) {
            // A union's language is the one its members share; it does not
            // colour the map, the members' own languages do.
            $role = $polity->kind->isFederal() ? AssignmentRole::LinguaFranca : AssignmentRole::Primary;
            $polity->assignments()->updateOrCreate(
                ['dimension' => Dimension::Languages, 'role' => $role, 'rank' => 1],
                ['nodeId' => $languoid->id],
            );
        }

        return $languoid;
    }

    /**
     * Names a dialect after the one polity speaking it: by the polity's
     * demonym, or by its name where it has no demonym. A capital territory
     * stands for its union. Empty when no single polity can be picked.
     */
    private function deriveDialectName(string $languageName, MultiLanguoidSource $source): string
    {
        $territory = null;
        if ($source->polities()->count() == 1) {
            $territory = $source->polities()->first();
        } else {
            $independent = $source->polities()->where(fn (Polity $polity) => $polity->kind !== PolityKind::Dependency);
            if ($independent->count() == 1) {
                $territory = $independent->first();
            }
        }

        if (! $territory) {
            return '';
        }

        if ($territory->kind === PolityKind::Archidistrict) {
            $territory = $territory->parent;
        }

        $adjective = $territory->nameOf(NameKind::DemonymAdjective)?->text;
        if ($adjective === null) {
            return $territory->nameText().' '.$languageName;
        }

        if ($adjective != $languageName) {
            return "$adjective $languageName";
        }

        // The language is named after the people: name the dialect after the
        // area instead, where the area's name allows it.
        if (in_array($territory->kind, [PolityKind::Independency, PolityKind::Mandate], true)) {
            $areaName = $territory->area->nameText();
            if (Str::endsWith($areaName, 'ia')) {
                return "{$areaName}n $languageName";
            }
        }

        return '';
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
        return collect(range($start, $end))->map(fn ($index) => NameNormalizer::trim($sheet->getCell([$index, $rowIndex])->getValue()))->takeWhile(fn ($ancestorName) => $ancestorName && $ancestorName != 'N/A')->reverse();
    }

    private function getMultilanguoidSourceKey(array|MultiLanguoidSource $source): string
    {
        if ($source instanceof MultiLanguoidSource) {
            return $source->glottologCode ? $source->glottologCode.':'.$source->notes : '';
        } else {
            return Arr::has($source, 'glottologCode') ? $source['glottologCode'].':'.$source['notes'] : '';
        }
    }

    /**
     * A sentence on where a family's languages are spoken. `$creoles` switches
     * from the family's own languages to the creoles it contributed to.
     */
    private function getNarrative(bool $creoles, Languoid $familyLanguoid, $territoryCountPerContinent): string
    {
        $familyName = $familyLanguoid->nameText();
        $members = $familyLanguoid->descendants();
        $memberIds = $creoles
            ? $members->where('nodes.kind', NodeKind::Creole)->pluck('nodes.id')
            : $members->outsideCreoles()->pluck('nodes.id');

        $territories = $this->territoriesSpeaking($memberIds);

        $continents = $territories->map(fn ($territory) => ['slug' => $territory->continent_slug, 'name' => $territory->continent_name, 'grammaticalNumber' => $territory->continent_grammatical_number])->groupBy('slug')->map(fn ($group) => ['count' => $group->count(), ...$group->first()])->sortBy('slug')->values();
        $regions = $territories->map(fn ($territory) => ['slug' => $territory->region_slug, 'name' => $territory->region_name, 'grammaticalNumber' => $territory->region_grammatical_number])->unique()->sortBy('slug')->values();
        $countries = $territories->map(fn ($territory) => ['slug' => $territory->state_slug, 'name' => $territory->state_name, 'grammaticalNumber' => $territory->state_grammatical_number])->unique()->sortBy('slug')->values();

        $narrative = '';
        $title = 'Languages of';
        if ($creoles) {
            $title = 'Creole languages influenced by';
        }

        if ($countries->count() > 0) {
            if ($countries->count() == 1) {
                $title = 'official language of';
                if ($creoles) {
                    $title = 'creole language influenced by';
                }

                $narrative = "{$territories->first()->languoid_name} is the only $title the {$familyName} family.";
            } elseif ($countries->count() <= 10) {
                $countryLinks = $countries->map(fn ($country) => $this->getTerritoryLink($country, 'country'))->toArray();
                $narrative = "$title the {$familyName} family can be found in {$this->formatList($countryLinks)}.";
            } else {
                $mainContinents = $continents->filter(fn ($continent) => 1. * $continent['count'] / $territoryCountPerContinent[$continent['slug']] ?? 0 > .2);
                if ($mainContinents->count() < $continents->count()) {
                    $mainContinentLinks = $mainContinents->map(fn ($continent) => $this->getTerritoryLink($continent, 'continent'))->toArray();
                    $narrative = "$title the {$familyName} family are concentrated mainly in {$this->formatList($mainContinentLinks)}";
                } elseif ($continents->count() == 1) {
                    $continentLinks = $continents->map(fn ($continent) => $this->getTerritoryLink($continent, 'continent'))->toArray();
                    $narrative = "$title the {$familyName} family can be found only in {$this->formatList($continentLinks)}";
                } else {
                    $continentLinks = $continents->map(fn ($continent) => $this->getTerritoryLink($continent, 'continent'))->toArray();
                    $narrative = "$title the {$familyName} family can be found in {$this->formatList($continentLinks)}";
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

    /** Joins as `$as` the default short name of the `$type` whose id is in `$idColumn`. */
    private function joinName(Builder $query, string $as, string $type, string $idColumn): Builder
    {
        return $query->leftJoin("names as $as", fn (JoinClause $join) => $join
            ->on("$as.named_id", '=', $idColumn)
            ->where("$as.named_type", '=', $type)
            ->where("$as.kind", '=', NameKind::Short->value)
            ->whereNull("$as.languoid_id"));
    }

    /**
     * Folds a staged language without any Glottolog code into the group of
     * the same name. Such a row names no language: a polity listed as
     * speaking "Slavic" speaks lects of that group, not a language called
     * Slavic. A language with a code stays a node of its own beside the group.
     */
    private function mergeCodelessLanguagesIntoGroups(): void
    {
        foreach ($this->languoids->all() as $key => $language) {
            if (! str_starts_with($key, NodeLevel::Language->value.':')) {
                continue;
            }
            $group = $this->languoids->get($this->stagingKey(NodeLevel::Group, $language->name));
            if (! $group || $language->sources()->contains(fn (MultiLanguoidSource $source) => (bool) $source->glottologCode)) {
                continue;
            }

            foreach ($language->sources() as $sourceKey => $source) {
                $target = $group->sources()->get($sourceKey);
                if (! $target) {
                    $group->sources()[$sourceKey] = $source;
                } else {
                    $this->mergeMultilanguoidSources($language, $target, $source);
                }
                foreach ($source->children() as $child) {
                    $child->parents()->transform(fn ($parent) => $parent === $language ? $group : $parent);
                }
            }

            foreach ($language->parents() as $parent) {
                foreach ($parent->sources() as $parentSource) {
                    $children = $parentSource->children();
                    foreach ($children->keys() as $childKey) {
                        if ($children[$childKey] !== $language) {
                            continue;
                        }
                        if ($children->contains(fn ($child) => $child === $group)) {
                            $children->forget($childKey);
                        } else {
                            $children[$childKey] = $group;
                        }
                    }
                }
                if (! $group->parents()->contains(fn ($groupParent) => $groupParent === $parent)) {
                    $group->parents()->push($parent);
                }
            }

            $this->languoids->forget($key);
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
            foreach ($otherSource->polities() as $polity) {
                $source->polities()->push($polity);
            }

            foreach ($otherSource->children() as $childLanguoid) {
                $source->children()->push($childLanguoid);
            }

            $languoid->sources()->forget($this->getMultilanguoidSourceKey($otherSource));
        }
    }

    private function populateLanguoidFamilyNarratives(): void
    {
        // Polities placing themselves, which are the ones the geoscheme counts.
        $territoryCountPerContinent = DB::table('polities')
            ->join('regions', 'regions.id', '=', 'polities.region_id')
            ->join('continents', 'continents.id', '=', 'regions.continent_id')
            ->groupBy('continents.slug')
            ->selectRaw('continents.slug, count(*) as territory_count')
            ->pluck('territory_count', 'slug');

        foreach (Languoid::with('names')->where('kind', NodeKind::Family)->get() as $familyLanguoid) {
            $narrative = trim($this->getNarrative(false, $familyLanguoid, $territoryCountPerContinent).' '.$this->getNarrative(true, $familyLanguoid, $territoryCountPerContinent));
            $familyLanguoid->style()->updateOrCreate([], ['narrative' => $narrative]);
        }
    }

    private function readCreoleLanguoids(Spreadsheet $spreadsheet, string $sheetName): void
    {
        $creoleSheet = $spreadsheet->getSheetByName($sheetName);
        $maxRowIndex = $creoleSheet->getHighestRow();
        for ($rowIndex = 3; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $creoleName = NameNormalizer::trim($creoleSheet->getCell([1, $rowIndex])->getValue());
            $name = NameNormalizer::trim($creoleSheet->getCell([3, $rowIndex])->getValue());
            if ($creoleName && $name) {
                $creoleLanguoid = $this->addOrUpdateMultiLanguoid($creoleName, LanguoidType::Creole);
                $this->addOrUpdateMultiLanguoid(
                    $this->getAncestorNames($creoleSheet, 4, 16, $rowIndex)->prepend($name),
                    LanguoidType::Lect,
                    [
                        'name' => NameNormalizer::trim($creoleSheet->getCell([17, $rowIndex])->getValue()),
                        'notes' => NameNormalizer::trim($creoleSheet->getCell([21, $rowIndex])->getValue()),
                        'status' => $this->readStatus(NameNormalizer::trim($creoleSheet->getCell([20, $rowIndex])->getValue())),
                        'glottologCode' => NameNormalizer::trim($creoleSheet->getCell([19, $rowIndex])->getValue()),
                        'isoCode' => NameNormalizer::trim($creoleSheet->getCell([18, $rowIndex])->getValue()),
                        'children' => [$creoleLanguoid],
                    ]
                );
            }
        }
    }

    private function readDialectLanguoids(string $fileName)
    {
        $dialectSheet = (new Xlsx())->load($fileName)->getSheet(0);
        $maxRowIndex = $dialectSheet->getHighestRow();
        for ($rowIndex = 2; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $dialectLanguoid = new MultiLanguoid(['name' => NameNormalizer::trim($dialectSheet->getCell([3, $rowIndex])->getValue())]);
            $dialectLanguoidSourceValues = [
                'name' => NameNormalizer::trim($dialectSheet->getCell([5, $rowIndex])->getValue()),
                'notes' => NameNormalizer::trim($dialectSheet->getCell([8, $rowIndex])->getValue()),
                'glottologCode' => NameNormalizer::trim($dialectSheet->getCell([7, $rowIndex])->getValue()),
                'isoCode' => NameNormalizer::trim($dialectSheet->getCell([6, $rowIndex])->getValue()),
            ];
            $key = $this->getMultilanguoidSourceKey($dialectLanguoidSourceValues);
            $dialectLanguoid->sources()[$key] = new MultiLanguoidSource($dialectLanguoidSourceValues);
            $this->dialectLanguoids->add($dialectLanguoid);
        }
    }

    /** Family colours, as hex. */
    private function readFamilyLanguoids(Spreadsheet $spreadsheet): void
    {
        $familySheet = $spreadsheet->getSheetByName('Ecoglossica');
        $maxRowIndex = $familySheet->getHighestRow();
        for ($rowIndex = 2; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $familyName = NameNormalizer::trim($familySheet->getCell([1, $rowIndex])->getValue());
            $color = Str::lower(ltrim(NameNormalizer::trim($familySheet->getCell([3, $rowIndex])->getValue()), '#'));
            $this->languoids->get($this->stagingKey(NodeLevel::Group, $familyName))?->languoid
                ?->style()->create(['color' => str_pad($color, 6, '0', STR_PAD_LEFT)]);
        }
    }

    private function readLanguoids(Spreadsheet $spreadsheet)
    {
        $speakingPolities = [];

        $languoidSheet = $spreadsheet->getSheetByName('Gaia Polyglotta');
        $maxRowIndex = $languoidSheet->getHighestRow();
        for ($rowIndex = 4; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $name = NameNormalizer::trim($languoidSheet->getCell([5, $rowIndex])->getValue());
            if ($name && $name != 'N/A') {
                $cultureName = NameNormalizer::culture($languoidSheet->getCell([9, $rowIndex])->getValue());
                $polity = null;
                if ($cultureName != 'N/A') {
                    $polity = $this->directory->find($cultureName);
                    if ($polity && isset($speakingPolities[$polity->id])) {
                        $this->warn("Languoid for territory {$polity->nameText()} already exists");

                        continue;
                    }

                    if (! $polity) {
                        $this->warn("Could not find a state or dependency named $cultureName");
                    }
                }

                $familyName = NameNormalizer::trim($languoidSheet->getCell([18, $rowIndex])->getValue());
                $isCreole = $familyName == 'Argot' || $familyName == 'Creole';

                $isoCode = NameNormalizer::trim($languoidSheet->getCell([32, $rowIndex])->getValue());
                if ($isoCode == 'xzz' || $isoCode == 'zxx') {
                    $isoCode = null;
                }

                $this->addOrUpdateMultiLanguoid(
                    $isCreole ? $name : $this->getAncestorNames($languoidSheet, 18, 30, $rowIndex)->prepend($name),
                    $isCreole ? LanguoidType::Creole : LanguoidType::Lect,
                    [
                        'name' => NameNormalizer::trim($languoidSheet->getCell([31, $rowIndex])->getValue()),
                        'notes' => NameNormalizer::trim($languoidSheet->getCell([35, $rowIndex])->getValue()),
                        'status' => $this->readStatus(NameNormalizer::trim($languoidSheet->getCell([34, $rowIndex])->getValue())),
                        'glottologCode' => NameNormalizer::trim($languoidSheet->getCell([33, $rowIndex])->getValue()),
                        'isoCode' => $isoCode,
                        'children' => [],
                        'polities' => $polity ? [$polity] : [],
                    ]
                );
                if ($polity) {
                    $speakingPolities[$polity->id] = true;
                }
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

    /**
     * The node's slug: its name's, unless a node of the other level already
     * has it. A group sharing its name with a language then gets `-group`
     * appended, whichever of the two comes first.
     */
    private function slugFor(string $name, NodeLevel $level): string
    {
        $slug = Str::slug($name);
        $existing = $this->nodesBySlug[$slug] ?? null;
        if (! $existing) {
            return $slug;
        }

        if ($existing->level === $level) {
            throw new \RuntimeException("Two {$level->value} languoids would both have the slug '$slug'; the second is named '$name'.");
        }

        $this->warn("The group $name shares its name with a language; its slug is $slug-group");
        if ($level === NodeLevel::Group) {
            return "$slug-group";
        }

        $existing->update(['slug' => "$slug-group"]);
        unset($this->nodesBySlug[$slug]);
        $this->nodesBySlug[$existing->slug] = $existing;

        return $slug;
    }

    private function stagingKey(NodeLevel $level, string $name): string
    {
        return "{$level->value}:$name";
    }

    /**
     * One row per atomic polity speaking one of `$languoidIds`, with its
     * region and continent and their names. A member lies in its union's
     * region.
     *
     * @param  Collection<int, int>  $languoidIds
     */
    private function territoriesSpeaking(Collection $languoidIds): Collection
    {
        $query = DB::table('assignments')
            ->join('polities', 'polities.id', '=', 'assignments.polity_id')
            ->leftJoin('polities as parents', 'parents.id', '=', 'polities.parent_id')
            ->join('regions', 'regions.id', '=', DB::raw('coalesce(polities.region_id, parents.region_id)'))
            ->join('continents', 'continents.id', '=', 'regions.continent_id');
        $this->joinName($query, 'languoid_names', 'node', 'assignments.node_id');
        $this->joinName($query, 'state_names', 'polity', 'polities.id');
        $this->joinName($query, 'region_names', 'region', 'regions.id');
        $this->joinName($query, 'continent_names', 'continent', 'continents.id');

        return $query
            ->where('assignments.dimension', Dimension::Languages->value)
            ->whereIn('assignments.node_id', $languoidIds)
            ->whereNotIn('polities.kind', array_map(fn (PolityKind $kind) => $kind->value, array_filter(PolityKind::cases(), fn (PolityKind $kind) => $kind->isFederal())))
            ->orderBy('assignments.id')
            ->select('languoid_names.text as languoid_name',
                'polities.slug as state_slug', 'state_names.text as state_name', 'state_names.grammatical_number as state_grammatical_number',
                'regions.slug as region_slug', 'region_names.text as region_name', 'region_names.grammatical_number as region_grammatical_number',
                'continents.slug as continent_slug', 'continent_names.text as continent_name', 'continent_names.grammatical_number as continent_grammatical_number')
            ->get();
    }

    /**
     * Warns about languages without a parent. Altera has none by design; one
     * that turns up is coloured as a group of its own.
     */
    private function warnAboutIsolates(): void
    {
        $isolates = Languoid::with('names')
            ->where('level', NodeLevel::Language)
            ->whereDoesntHave('parents')
            ->get();
        foreach ($isolates as $isolate) {
            $this->warn("Language {$isolate->nameText()} has no parent and is coloured as its own group");
        }
    }
}
