<?php

namespace App\Console\Commands;

use App\Console\Concerns\ResetsTables;
use App\Enums\GrammaticalNumber;
use App\Enums\NameKind;
use App\Enums\PolityKind;
use App\Models\Area;
use App\Models\Continent;
use App\Models\Landmass;
use App\Models\Model;
use App\Models\Polity;
use App\Models\Quarter;
use App\Models\Region;
use App\Support\Import\NameNormalizer;
use App\Support\Import\PolityDirectory;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Imports the geoscheme and every polity with its names, and replaces what
 * was there. Polities cascade to their flags, geometries and assignments, so
 * every other importer has to run again afterwards; `import:world` runs them
 * in order.
 */
class ImportPolities extends Command
{
    use ResetsTables;

    /** The morph aliases this importer writes names for. */
    private const NAMED_TYPES = ['area', 'continent', 'landmass', 'polity', 'quarter', 'region'];

    protected $description = 'Import the geoscheme and the polities, replacing both';

    protected $signature = 'import:polities {spreadsheet} {--officialNames=} {--representations=}';

    /** @var Collection<string, Area> */
    private Collection $areas;

    /**
     * Each atomic polity's short name with its grammatical number, area and
     * region, from the reference sheet.
     *
     * @var Collection<string, array{grammaticalNumber: GrammaticalNumber, areaName: string, regionName: string}>
     */
    private Collection $references;

    /** @var Collection<string, Region> */
    private Collection $regions;

    public function handle(): int
    {
        $this->reset();

        $spreadsheet = (new Xlsx())->load($this->argument('spreadsheet'));

        $this->readReferences($spreadsheet->getSheetByName('GeoRef'));
        $this->readGeoscheme($spreadsheet->getSheetByName('Geography Raw'));
        $this->readPolities($spreadsheet->getSheetByName('Columns of the World'));

        if ($this->option('officialNames')) {
            $this->readOfficialNames($this->option('officialNames'));
        }

        if ($this->option('representations')) {
            $this->readRepresentations($this->option('representations'));
        }

        $this->validate();

        return Command::SUCCESS;
    }

    /**
     * The demonym columns of a row: prefix, noun and adjective, each null when
     * the sheet has none. The sheet has one demonym column, used for both
     * noun and adjective.
     *
     * @return array{demonym_prefix: ?string, demonym_noun: ?string, demonym_adjective: ?string}
     */
    private function demonymOf(Worksheet $sheet, int $rowIndex): array
    {
        $prefix = $sheet->getCell([8, $rowIndex])->getValue();
        $noun = $sheet->getCell([9, $rowIndex])->getValue();

        return [
            NameKind::DemonymPrefix->value => $prefix === 0 ? null : $prefix,
            NameKind::DemonymNoun->value => $noun === 0 ? null : $noun,
            NameKind::DemonymAdjective->value => $noun === 0 ? null : $noun,
        ];
    }

    /**
     * @param  class-string<Model>  $model
     * @param  Collection<string, Model>  $existing
     */
    private function firstOrCreatePlace(string $model, Collection $existing, string $name, array $attributes = [], GrammaticalNumber $number = GrammaticalNumber::None): Model
    {
        if (! $existing->has($name)) {
            $place = $model::create([...$attributes, 'slug' => Str::slug($name)]);
            $place->names()->create(['kind' => NameKind::Short, 'text' => $name, 'grammaticalNumber' => $number]);
            $existing[$name] = $place;
        }

        return $existing[$name];
    }

    /** @return array{areaId: int, regionId: int} from the reference sheet */
    private function placementOf(string $name): array
    {
        return [
            'areaId' => $this->areas[$this->references[$name]['areaName']]->id,
            'regionId' => $this->regions[$this->references[$name]['regionName']]->id,
        ];
    }

    private function readGeoscheme(Worksheet $sheet): void
    {
        $landmasses = new Collection();
        $continents = new Collection();
        $quarters = new Collection();
        $this->regions = new Collection();
        $this->areas = new Collection();

        $maxRowIndex = $sheet->getHighestRow();
        for ($rowIndex = 2; $rowIndex <= $maxRowIndex; $rowIndex++) {
            if ($sheet->getCell([2, $rowIndex])->getValue() === null) {
                break;
            }

            $areaName = NameNormalizer::area($sheet->getCell([2, $rowIndex])->getValue());

            $landmass = $this->firstOrCreatePlace(Landmass::class, $landmasses, $sheet->getCell([6, $rowIndex])->getValue());
            $continent = $this->firstOrCreatePlace(Continent::class, $continents, $sheet->getCell([5, $rowIndex])->getValue(), ['landmassId' => $landmass->id]);
            $region = $this->firstOrCreatePlace(Region::class, $this->regions, $sheet->getCell([4, $rowIndex])->getValue(), ['continentId' => $continent->id]);

            // An area belongs to a quarter only when it lies within one region.
            // A few areas straddle regions; their polities carry the region.
            $regionsOfArea = $this->references->where('areaName', $areaName)->pluck('regionName')->unique();
            $attributes = [];
            if ($regionsOfArea->count() == 1) {
                $quarter = $this->firstOrCreatePlace(Quarter::class, $quarters, $sheet->getCell([3, $rowIndex])->getValue(), ['regionId' => $region->id]);
                $attributes = ['quarterId' => $quarter->id];
            }

            $this->firstOrCreatePlace(Area::class, $this->areas, $areaName, $attributes, $this->readGrammaticalNumber($sheet->getCell([1, $rowIndex])->getValue()));
        }
    }

    private function readGrammaticalNumber(?string $value): GrammaticalNumber
    {
        return match ($value) {
            '1' => GrammaticalNumber::Singular,
            '2' => GrammaticalNumber::Plural,
            default => GrammaticalNumber::None,
        };
    }

    private function readOfficialNames(string $fileName): void
    {
        $directory = new PolityDirectory();

        $sheet = (new Xlsx())->load($fileName)->getSheet(0);
        $maxRowIndex = $sheet->getHighestRow();
        for ($rowIndex = 1; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $name = $sheet->getCell([1, $rowIndex])->getValue();
            $polity = $name === null ? null : $directory->find($name);
            if ($polity) {
                $polity->names()->create([
                    'kind' => NameKind::Official,
                    'text' => $sheet->getCell([2, $rowIndex])->getValue(),
                    'grammaticalNumber' => $this->readGrammaticalNumber($sheet->getCell([3, $rowIndex])->getValue()),
                ]);
            }
        }
    }

    /**
     * The world sheet, in three passes: unions first, so that members and
     * dependencies can find their parent; then members and unitary polities;
     * then dependencies, whose parent may be either.
     */
    private function readPolities(Worksheet $sheet): void
    {
        /** @var Collection<string, Polity> $federations */
        $federations = new Collection();
        /** @var Collection<string, Polity> $topLevel federations and unitary polities */
        $topLevel = new Collection();
        /** @var array<string, array> $unionDemonyms */
        $unionDemonyms = [];

        $maxRowIndex = $sheet->getHighestRow();
        foreach (['unions', 'members and unitary', 'dependencies'] as $pass) {
            for ($rowIndex = 4; $rowIndex <= $maxRowIndex; $rowIndex++) {
                if ($sheet->getCell([1, $rowIndex])->getValue() === null || $sheet->getCell([2, $rowIndex])->getValue() === null) {
                    continue;
                }

                $kind = PolityKind::tryFrom((string) $sheet->getCell([3, $rowIndex])->getValue());
                $countryName = NameNormalizer::country($sheet->getCell([1, $rowIndex])->getValue());
                $cultureName = NameNormalizer::country($sheet->getCell([2, $rowIndex])->getValue());

                if (! $this->references->has($cultureName) && ! $kind?->isFederal()) {
                    $this->warn("Could not determine area for $cultureName");

                    continue;
                }

                $rowPass = match (true) {
                    $kind === null => null,
                    $kind->isFederal() => 'unions',
                    $kind === PolityKind::Dependency => 'dependencies',
                    default => 'members and unitary',
                };
                if ($rowPass !== $pass) {
                    continue;
                }

                $code = (string) $sheet->getCell([7, $rowIndex])->getValue();
                $capital = NameNormalizer::trim($sheet->getCell([11, $rowIndex])->getValue());
                if (NameNormalizer::country($capital) == $countryName) {
                    $capital = null;
                }
                $population = $sheet->getCell([31, $rowIndex])->getValue();
                $attributes = [
                    'kind' => $kind,
                    'capital' => $capital,
                    'areaKm2' => $sheet->getCell([22, $rowIndex])->getValue(),
                    'population' => is_int($population) ? $population : null,
                ];
                $demonym = $this->demonymOf($sheet, $rowIndex);

                if ($kind->isFederal()) {
                    $areaName = NameNormalizer::area($sheet->getCell([12, $rowIndex])->getValue());
                    $regionName = $sheet->getCell([14, $rowIndex])->getValue();
                    $this->validateCode($code, $countryName);

                    $polity = Polity::create([
                        ...$attributes,
                        'slug' => Str::slug($countryName),
                        'code' => $code,
                        'areaId' => $this->areas[$areaName]->id,
                        'regionId' => $this->regions[$regionName]->id,
                    ]);
                    $this->writeNames($polity, $countryName, GrammaticalNumber::None, $demonym);

                    $federations[$countryName] = $polity;
                    $topLevel[$countryName] = $polity;
                    $unionDemonyms[$countryName] = $demonym;
                } elseif ($kind->isMember()) {
                    [, $memberCode] = explode('-', $code);
                    $this->validateCode($memberCode, $cultureName);

                    $federation = $federations->get($countryName);
                    if (! $federation) {
                        $this->warn("Could not determine federal state $countryName for federated state $cultureName");

                        continue;
                    }

                    $polity = Polity::create([
                        ...$attributes,
                        'slug' => Str::slug($cultureName),
                        'code' => $memberCode,
                        'parentId' => $federation->id,
                    ]);
                    // The sheet repeats the union's demonym on every member;
                    // a member keeps one only where it differs.
                    if ($demonym === $unionDemonyms[$countryName]) {
                        $demonym = [];
                    }
                    $this->writeNames($polity, $cultureName, $this->references[$cultureName]['grammaticalNumber'], $demonym);
                } elseif ($kind === PolityKind::Dependency) {
                    $code = Str::substr($code, 4);

                    $parent = $topLevel->get($countryName);
                    if (! $parent) {
                        $this->warn("Could not determine country $countryName for dependency $cultureName");

                        continue;
                    }
                    $this->validateCode($code, $cultureName);

                    $polity = Polity::create([
                        ...$attributes,
                        ...$this->placementOf($cultureName),
                        'slug' => Str::slug($cultureName),
                        'code' => $code,
                        'parentId' => $parent->id,
                    ]);
                    $this->writeNames($polity, $cultureName, $this->references[$cultureName]['grammaticalNumber'], $demonym);
                } else {
                    // A unitary polity can span several rows; the first one counts.
                    if ($topLevel->has($countryName)) {
                        continue;
                    }
                    if ($kind === PolityKind::Mandate) {
                        $code = Str::substr($code, 4);
                    }
                    $this->validateCode($code, $countryName);

                    $polity = Polity::create([
                        ...$attributes,
                        ...$this->placementOf($countryName),
                        'slug' => Str::slug($countryName),
                        'code' => $code,
                    ]);
                    $this->writeNames($polity, $countryName, $this->references[$countryName]['grammaticalNumber'], $demonym);

                    $topLevel[$countryName] = $polity;
                }
            }
        }
    }

    /** The reference sheet: one row per atomic polity. */
    private function readReferences(Worksheet $sheet): void
    {
        $this->references = new Collection();

        $maxRowIndex = $sheet->getHighestRow();
        for ($rowIndex = 2; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $regionName = $sheet->getCell([3, $rowIndex])->getValue();
            if (! $regionName) {
                break;
            }

            $name = $sheet->getCell([5, $rowIndex])->getValue();
            $number = Str::startsWith($name, ['the ', 'The '])
                ? GrammaticalNumber::Singular
                : $this->readGrammaticalNumber($sheet->getCell([6, $rowIndex])->getValue());

            $this->references[NameNormalizer::country($name)] = [
                'grammaticalNumber' => $number,
                'areaName' => $sheet->getCell([4, $rowIndex])->getValue(),
                'regionName' => $regionName,
            ];
        }
    }

    /** Region colours, as hex. */
    private function readRepresentations(string $fileName): void
    {
        $regionIds = DB::table('names')
            ->where('named_type', 'region')->where('kind', NameKind::Short->value)->whereNull('languoid_id')
            ->pluck('named_id', 'text');

        $sheet = (new Xlsx())->load($fileName)->getSheet(0);
        $maxRowIndex = $sheet->getHighestRow();
        for ($rowIndex = 2; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $regionId = $regionIds[$sheet->getCell([1, $rowIndex])->getValue()] ?? null;
            if ($regionId) {
                $color = Str::lower(ltrim((string) $sheet->getCell([2, $rowIndex])->getValue(), '#'));
                Region::whereKey($regionId)->update(['color' => str_pad($color, 6, '0', STR_PAD_LEFT)]);
            }
        }
    }

    /**
     * Deletes the polities and the geoscheme. Members and dependencies go
     * before their parents, which they reference. Names have no foreign key
     * and are deleted explicitly.
     */
    private function reset(): void
    {
        DB::table('names')->whereIn('named_type', self::NAMED_TYPES)->delete();
        DB::table('polities')->whereNotNull('parent_id')->delete();
        $this->resetTable('polities');
        foreach (['areas', 'quarters', 'regions', 'continents', 'landmasses'] as $table) {
            $this->resetTable($table);
        }
    }

    /**
     * Checks what the sheet cannot: that placements agree with the geoscheme,
     * and that every union has members.
     */
    private function validate(): void
    {
        $misplaced = DB::table('polities')
            ->join('areas', 'areas.id', '=', 'polities.area_id')
            ->join('quarters', 'quarters.id', '=', 'areas.quarter_id')
            ->whereColumn('quarters.region_id', '<>', 'polities.region_id')
            ->pluck('polities.slug');
        foreach ($misplaced as $slug) {
            $this->warn("Polity $slug lies in a different region from its area's quarter");
        }

        $kinds = fn (callable $test) => array_values(array_filter(PolityKind::cases(), $test));
        $empty = Polity::query()
            ->whereIn('kind', $kinds(fn (PolityKind $kind) => $kind->isFederal()))
            ->whereDoesntHave('children', fn ($query) => $query->whereIn('kind', $kinds(fn (PolityKind $kind) => $kind->isMember())))
            ->pluck('slug');
        foreach ($empty as $slug) {
            $this->warn("Union $slug has no members");
        }
    }

    /**
     * Warns about a code that does not abbreviate its name: one with letters
     * the name lacks, a different first letter, or letters out of order.
     */
    private function validateCode(string $code, string $name): void
    {
        if (! Str::containsAll($name, str_split($code), true)) {
            $this->warn("Code $code for $name contains characters that are not present in the name.");

            return;
        }

        if (! Str::startsWith($name, $code[0])) {
            $this->warn("Code $code for $name does not start with the same character as the name.");
        }

        if (Str::length($code) > 2 && ! Str::contains(Str::after($name, Str::lower($code[1])), $code[2], true)) {
            $this->warn("Code $code for $name contains characters in an irregular order.");
        }
    }

    /** @param  array<string, ?string>  $demonym  name kind => text */
    private function writeNames(Polity $polity, string $name, GrammaticalNumber $number, array $demonym): void
    {
        $polity->names()->create(['kind' => NameKind::Short, 'text' => $name, 'grammaticalNumber' => $number]);
        foreach ($demonym as $kind => $text) {
            if ($text !== null) {
                $polity->names()->create(['kind' => NameKind::from($kind), 'text' => $text]);
            }
        }
    }
}
