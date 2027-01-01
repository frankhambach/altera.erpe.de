<?php

namespace App\Models;

use App\Enums\PolityKind;
use App\Enums\ShapeKind;
use App\Exceptions\DomainRuleViolation;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The outline of one thing: a polity's land or waters, or a thematic zone.
 *
 * `polygons` holds one entry per polygon, with its bounding box and its rings
 * as lists of ids in `arcs`; a negative id means the ring follows that arc
 * backwards. It is null for a point. The arcs exist in every resolution, so a
 * shape is stored once.
 *
 * Only atomic polities have shapes. A union's outline is merged from its
 * members' and never stored.
 */
class Shape extends Model
{
    public $timestamps = false;

    protected $casts = [
        'kind' => ShapeKind::class,
        'polygons' => 'array',
    ];

    protected $fillable = [
        'areaKm2', 'centreLat', 'centreLon', 'east', 'kind', 'nodeId', 'north', 'polityId', 'polygons', 'south', 'west',
    ];

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function polity(): BelongsTo
    {
        return $this->belongsTo(Polity::class);
    }

    protected static function booted(): void
    {
        static::saving(function (Shape $shape) {
            if ($shape->isDirty(['kind', 'node_id', 'polity_id'])) {
                $shape->validateOwner();
            }
        });
    }

    /**
     * Checks that a zone belongs to a node and every other shape to a polity
     * with land of its own. The database enforces the first part too, except
     * on SQLite; the polity's kind is in another table and is checked only here.
     */
    private function validateOwner(): void
    {
        $isZone = $this->kind === ShapeKind::Zone;
        if (($this->nodeId !== null) !== $isZone || ($this->polityId !== null) === $isZone) {
            throw new DomainRuleViolation($isZone
                ? 'A zone shape belongs to a node and to no polity.'
                : "A {$this->kind->value} shape belongs to a polity and to no node.");
        }
        if ($isZone) {
            return;
        }

        $polityKind = Polity::query()->whereKey($this->polityId)->value('kind');
        if ($polityKind instanceof PolityKind && ! $polityKind->isAtomic()) {
            throw new DomainRuleViolation("A {$polityKind->value} has no shape of its own; its members have.");
        }
    }
}
