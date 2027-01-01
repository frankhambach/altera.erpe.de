<?php

namespace App\Models;

use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\PolityKind;
use App\Exceptions\DomainRuleViolation;
use App\Support\HasNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A polity: any arrangement of power on the map. `kind` says which, and with
 * it whether the polity has a parent and where its geoscheme placement comes
 * from.
 *
 * The helpers that combine a polity with its parent read loaded relations
 * only; eager load `parent` (and what they read from it) where they are used.
 */
class Polity extends Model
{
    use HasNames;

    protected $casts = [
        'kind' => PolityKind::class,
    ];

    protected $fillable = ['areaId', 'areaKm2', 'capital', 'code', 'kind', 'parentId', 'population', 'regionId', 'slug'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * The polity's value in a taxonomy dimension, read from the loaded
     * `assignments`. The lowest rank wins where there are several.
     */
    public function assignment(Dimension $dimension, AssignmentRole $role = AssignmentRole::Primary): ?Assignment
    {
        return $this->assignments
            ->filter(fn (Assignment $assignment) => $assignment->dimension === $dimension && $assignment->role === $role)
            ->sortBy('rank')
            ->first();
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** Its borders with its neighbours, as seen from its side; none for a union. */
    public function borders(): HasMany
    {
        return $this->hasMany(Border::class);
    }

    /** Members and dependencies. */
    public function children(): HasMany
    {
        return $this->hasMany(Polity::class, 'parent_id');
    }

    /** The area the polity lies in: its own, or for a member its parent's. */
    public function effectiveArea(): ?Area
    {
        return $this->kind->inheritsPlacement() ? $this->parent?->area : $this->area;
    }

    /** The region the polity lies in: its own, or for a member its parent's. */
    public function effectiveRegion(): ?Region
    {
        return $this->kind->inheritsPlacement() ? $this->parent?->region : $this->region;
    }

    public function flag(): HasOne
    {
        return $this->hasOne(Flag::class);
    }

    /** The code as written in full: `ABC` at the top level, `ABC-XY` below it. */
    public function fullCode(): string
    {
        return $this->parentId === null ? $this->code : "{$this->parent->code}-{$this->code}";
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Polity::class, 'parent_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** Polities that are cells of the land partition: everything but unions. */
    public function scopeAtomic(Builder $query): Builder
    {
        $federal = array_filter(PolityKind::cases(), fn (PolityKind $kind) => $kind->isFederal());

        return $query->whereNotIn('polities.kind', $federal);
    }

    public function scopeTopLevel(Builder $query): Builder
    {
        return $query->whereNull('polities.parent_id');
    }

    /** Its land, and its waters at sea and on lakes; none for a union. */
    public function shapes(): HasMany
    {
        return $this->hasMany(Shape::class);
    }

    protected static function booted(): void
    {
        static::saving(function (Polity $polity) {
            if ($polity->isDirty(['kind', 'parent_id', 'area_id', 'region_id'])) {
                $polity->validateStructure();
            }
        });
    }

    /**
     * Checks the rules that tie kind, parent and placement together. The
     * database enforces the row-local ones too, except on SQLite; whether the
     * parent's kind fits spans two rows and is checked only here.
     */
    private function validateStructure(): void
    {
        $kind = $this->kind;
        $describe = "{$kind->value} '{$this->slug}'";

        if ($kind->hasParent()) {
            if ($this->parentId === null) {
                throw new DomainRuleViolation("The {$describe} needs a parent.");
            }
            $parentKind = $this->relationLoaded('parent') && $this->parent?->getKey() === $this->parentId
                ? $this->parent->kind
                : static::query()->whereKey($this->parentId)->value('kind');
            if (! in_array($parentKind, $kind->allowedParentKinds(), true)) {
                $found = $parentKind?->value ?? 'missing polity';
                throw new DomainRuleViolation("The {$describe} cannot belong to a {$found}.");
            }
        } elseif ($this->parentId !== null) {
            throw new DomainRuleViolation("The {$describe} cannot have a parent.");
        }

        if (($this->areaId === null) !== ($this->regionId === null)) {
            throw new DomainRuleViolation("The {$describe} needs both an area and a region, or neither.");
        }
        if ($kind->inheritsPlacement() && $this->areaId !== null) {
            throw new DomainRuleViolation("The {$describe} takes its placement from its parent and cannot have its own.");
        }
        if (! $kind->inheritsPlacement() && $this->areaId === null) {
            throw new DomainRuleViolation("The {$describe} needs an area and a region.");
        }
    }
}
