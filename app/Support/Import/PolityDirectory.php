<?php

namespace App\Support\Import;

use App\Enums\NameKind;
use App\Models\Name;
use App\Models\Polity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every polity, looked up by the default English name the source files use.
 *
 * Loads all polities with their names, parents and areas once, so that an
 * importer resolves a few thousand rows without a query per row. Build it
 * after the polities exist; it does not see polities created later.
 */
class PolityDirectory
{
    /** @var array<string, int[]> name text => polity ids, oldest first */
    private array $byOfficialName = [];

    /** @var array<string, int[]> name text => polity ids, oldest first */
    private array $byShortName = [];

    /** @var Collection<int, Polity> */
    private Collection $polities;

    public function __construct()
    {
        $this->polities = Polity::query()
            ->with(['names', 'parent.names', 'area.names'])
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        foreach ($this->polities as $polity) {
            foreach ($polity->names as $name) {
                /** @var Name $name */
                if ($name->languoidId !== null) {
                    continue;
                }
                match ($name->kind) {
                    NameKind::Short => $this->byShortName[$name->text][] = $polity->id,
                    NameKind::Official => $this->byOfficialName[$name->text][] = $polity->id,
                    default => null,
                };
            }
        }
    }

    /**
     * Every polity going by `$name`, oldest first: those with it as their
     * short name, then, if asked, those with it as their official name.
     *
     * @return Collection<int, Polity>
     */
    public function candidates(string $name, bool $includeOfficial = false): Collection
    {
        $ids = $this->byShortName[$name] ?? [];
        if ($includeOfficial) {
            $ids = array_merge($ids, $this->byOfficialName[$name] ?? []);
        }

        // The source files are not consistent in case and accents ("germany",
        // "He'Sapa"). Leave those to the column's collation, as a query would.
        if ($ids === []) {
            $ids = $this->matchByCollation($name, $includeOfficial);
        }

        return collect(array_unique($ids))->map(fn (int $id) => $this->polities[$id])->values();
    }

    /**
     * The polity going by `$name`. A short name wins over an official one, and
     * the oldest polity wins among several with the same name.
     */
    public function find(string $name, bool $includeOfficial = false): ?Polity
    {
        return $this->candidates($name, $includeOfficial)->first();
    }

    public function get(int $id): ?Polity
    {
        return $this->polities->get($id);
    }

    /** @return int[] polity ids, short names first, oldest first */
    private function matchByCollation(string $name, bool $includeOfficial): array
    {
        $kinds = $includeOfficial ? [NameKind::Short, NameKind::Official] : [NameKind::Short];

        return DB::table('names')
            ->where('named_type', (new Polity)->getMorphClass())
            ->whereIn('kind', $kinds)
            ->whereNull('languoid_id')
            ->where('text', $name)
            ->orderByRaw('kind = ? desc', [NameKind::Short->value])
            ->orderBy('named_id')
            ->pluck('named_id')
            ->filter(fn (int $id) => $this->polities->has($id))
            ->all();
    }
}
