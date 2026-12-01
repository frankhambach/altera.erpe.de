<?php

namespace App\Map;

use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\NameKind;
use App\Enums\NodeKind;
use App\Enums\PolityKind;
use App\Models\Area;
use App\Models\Faith;
use App\Models\Languoid;
use App\Models\Name;
use App\Models\Polity;
use App\Models\Region;
use App\Models\Script;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * What the almanach shows about one polity. Every kind has the same shape;
 * the kind says how to word it.
 */
class PolityDetail
{
    private const GEOSCHEME = ['area.names', 'area.quarter.names', 'region.names', 'region.continent.names', 'region.continent.landmass.names'];

    public function build(string $slug): array
    {
        $members = array_filter(PolityKind::cases(), fn (PolityKind $kind) => $kind->isMember());

        /** @var Polity $polity */
        $polity = Polity::query()
            ->with([
                'names', 'flag', 'assignments', 'parent.names',
                'children' => fn (HasMany $query) => $query->whereIn('kind', $members)->orderBy('slug'),
            ])
            ->where('slug', $slug)
            ->firstOrFail();
        $polity->load($polity->kind->inheritsPlacement()
            ? array_map(fn (string $path) => "parent.$path", self::GEOSCHEME)
            : self::GEOSCHEME);

        $area = $polity->effectiveArea();
        $region = $polity->effectiveRegion();

        return [
            'slug' => $polity->slug,
            'kind' => $polity->kind->value,
            'selfRule' => $polity->kind->selfRule()->value,
            'name' => $this->name($polity->nameOf()),
            'officialName' => $this->name($polity->nameOf(NameKind::Official)),
            'demonym' => $polity->demonym(),
            'capital' => $polity->capital,
            'area' => $polity->areaKm2,
            'population' => $polity->population,
            'memberSlugs' => $polity->kind->isFederal() ? $polity->children->pluck('slug')->all() : null,
            'flag' => $polity->flag?->only('attribution', 'shape'),
            'parent' => $polity->parent ? [
                'slug' => $polity->parent->slug,
                'kind' => $polity->parent->kind->value,
                'name' => $this->name($polity->parent->nameOf()),
                'officialName' => $this->name($polity->parent->nameOf(NameKind::Official)),
                'capital' => $polity->parent->capital,
            ] : null,
            'geoscheme' => $this->geoscheme($area, $region),
            'languoid' => $this->languoid($polity),
            'script' => $this->script($polity),
            'faith' => $this->faith($polity),
            'epidoxy' => $this->epidoxy($polity),
        ];
    }

    private function epidoxy(Polity $polity): ?array
    {
        $assignment = $polity->assignment(Dimension::Epidoxies);
        if (! $assignment) {
            return null;
        }

        return ['name' => $assignment->node()->with('names')->first()->nameText()];
    }

    private function faith(Polity $polity): ?array
    {
        $assignment = $polity->assignment(Dimension::Religions);
        if (! $assignment) {
            return null;
        }

        /** @var Faith $sect */
        $sect = Faith::with(['names', 'parents.names'])->findOrFail($assignment->nodeId);

        return [
            'sect' => $sect->nameText(),
            'religion' => $sect->parents->first()?->nameText(),
        ];
    }

    private function geoscheme(Area $area, Region $region): array
    {
        return [
            'area' => ['name' => $this->name($area->nameOf())],
            'quarter' => $area->quarter ? ['name' => $this->name($area->quarter->nameOf())] : null,
            'region' => ['name' => $this->name($region->nameOf())],
            'continent' => ['name' => $this->name($region->continent->nameOf())],
            'landmass' => ['name' => $this->name($region->continent->landmass->nameOf())],
        ];
    }

    /**
     * The polity's language: its own, or for a union the lingua franca of its
     * members. A creole lists its parents, each with its own family and genus.
     */
    private function languoid(Polity $polity): ?array
    {
        $role = $polity->kind->isFederal() ? AssignmentRole::LinguaFranca : AssignmentRole::Primary;
        $assignment = $polity->assignment(Dimension::Languages, $role);
        if (! $assignment) {
            return null;
        }

        $lineage = ['names', 'source.languoidSource', 'families.names', 'families.style', 'genera.names'];
        /** @var Languoid $languoid */
        $languoid = Languoid::query()
            ->with([
                ...$lineage,
                'parents.parents.names', 'parents.parents.source.languoidSource',
                ...array_map(fn (string $path) => "parents.$path", $lineage),
            ])
            ->findOrFail($assignment->nodeId);

        $result = [...$this->serializeLanguoid($languoid), 'role' => $role->value];
        if ($languoid->kind === NodeKind::Creole) {
            $result['parents'] = $languoid->parents
                ->sortBy(fn (Languoid $parent) => $parent->nameText())
                ->map(fn (Languoid $parent) => $this->serializeLanguoid($parent))
                ->values()
                ->all();
        }

        return $result;
    }

    /** @return array{name: string, grammaticalNumber: string}|null */
    private function name(?Name $name): ?array
    {
        return $name ? [
            'name' => $name->text,
            'grammaticalNumber' => $name->grammaticalNumber->value,
        ] : null;
    }

    /** The one item, or null where there are none or several. */
    private function only(Collection $items): mixed
    {
        return $items->count() === 1 ? $items->first() : null;
    }

    private function script(Polity $polity): ?array
    {
        $assignment = $polity->assignment(Dimension::Scripts);
        if (! $assignment) {
            return null;
        }

        /** @var Script $script */
        $script = Script::with(['names', 'typology', 'source.scriptSource'])->findOrFail($assignment->nodeId);
        $typology = $script->typology;

        return [
            'name' => $script->nameText(),
            'code' => $typology?->code,
            'type' => $typology?->type?->value,
            'case' => $typology?->case?->value,
            'flow' => $typology?->flow?->value,
            'fitting' => $typology?->fitting?->value,
            'format' => $typology?->format?->value,
            'horizontalOrientation' => $typology?->horizontalOrientation?->value,
            'verticalOrientation' => $typology?->verticalOrientation?->value,
            'source' => $script->source ? [
                'name' => $script->source->name,
                'notes' => $script->source->notes,
                'isoCode' => $script->source->scriptSource?->isoCode,
            ] : null,
        ];
    }

    /**
     * A languoid with its source. A dialect names the language it belongs to.
     * Anything but a creole names its family and genus where it has exactly
     * one besides itself: a lect directly below a family has no genus, and a
     * creole's parent may be a group, such as a genus, that still has a
     * family. A creole has one per parent line and lists its parents instead.
     */
    private function serializeLanguoid(Languoid $languoid): array
    {
        $result = [
            'id' => $languoid->id,
            'name' => $languoid->nameText(),
            'type' => $languoid->kind?->value,
            'source' => $this->source($languoid),
        ];

        if ($languoid->kind === NodeKind::Dialect && $languoid->relationLoaded('parents')) {
            $parent = $languoid->parents->first();
            $result['parent'] = [
                'id' => $parent->id,
                'name' => $parent->nameText(),
                'type' => $parent->kind?->value,
                'source' => $this->source($parent),
            ];
        }

        if ($languoid->kind !== NodeKind::Creole) {
            $isOther = fn (Languoid $ancestor) => $ancestor->id !== $languoid->id;
            if ($family = $this->only($languoid->families->filter($isOther))) {
                $result['family'] = [
                    'id' => $family->id,
                    'name' => $family->nameText(),
                    'narrative' => $family->style?->narrative,
                ];
            }
            if ($genus = $this->only($languoid->genera->filter($isOther))) {
                $result['genus'] = [
                    'id' => $genus->id,
                    'name' => $genus->nameText(),
                ];
            }
        }

        return $result;
    }

    private function source(Languoid $languoid): array
    {
        $source = $languoid->source;
        if (! $source) {
            return [];
        }

        return [
            'name' => $source->name,
            'notes' => $source->notes,
            'glottologCode' => $source->languoidSource?->glottologCode,
            'isoCode' => $source->languoidSource?->isoCode,
            'status' => $source->languoidSource?->status?->value,
        ];
    }
}
