<?php

namespace App\Models;

use App\Enums\Dimension;
use App\Enums\NodeKind;
use App\Enums\NodeLevel;
use App\Exceptions\DomainRuleViolation;
use App\Support\HasNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A node of a taxonomy graph: a language or language group, a script, a
 * religion or sect, an epidoxy. One table holds every dimension.
 *
 * Each dimension has a subclass that scopes its queries to that dimension and
 * sets it on create. Rows read through `Node` itself are hydrated into their
 * dimension's subclass, so an assignment's node is a `Languoid`, a `Script`
 * and so on. Every subclass shares the morph alias `node`.
 *
 * `kind` is derived by the graph rebuild. Do not set it anywhere else.
 */
class Node extends Model
{
    use HasNames;

    /** The dimension a subclass is confined to; null on `Node` itself. */
    public const DIMENSION = null;

    protected $casts = [
        'dimension' => Dimension::class,
        'kind' => NodeKind::class,
        'level' => NodeLevel::class,
    ];

    protected $fillable = ['level', 'slug'];

    protected $table = 'nodes';

    /** Every node this one descends from, itself included at depth 0. */
    public function ancestors(): BelongsToMany
    {
        return $this->belongsToMany(static::class, 'node_ancestors', 'descendant_id', 'ancestor_id')
            ->withPivot('depth');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function children(): BelongsToMany
    {
        return $this->belongsToMany(static::class, 'node_edges', 'parent_id', 'child_id');
    }

    /** Every node descending from this one, itself included at depth 0. */
    public function descendants(): BelongsToMany
    {
        return $this->belongsToMany(static::class, 'node_ancestors', 'ancestor_id', 'descendant_id')
            ->withPivot('depth');
    }

    /** Foreign keys to nodes are `node_id` whichever subclass holds them. */
    public function getForeignKey(): string
    {
        return 'node_id';
    }

    public function getMorphClass(): string
    {
        return 'node';
    }

    /**
     * Hydrates a row read through `Node` into its dimension's subclass. A row
     * selected without its `dimension` column stays a plain `Node`.
     */
    public function newFromBuilder($attributes = [], $connection = null)
    {
        $attributes = (array) $attributes;
        if (static::class !== self::class || ! isset($attributes['dimension'])) {
            return parent::newFromBuilder($attributes, $connection);
        }

        $class = Dimension::from($attributes['dimension'])->nodeClass();
        $model = (new $class)->newInstance([], true);
        $model->setRawAttributes($attributes, true);
        $model->setConnection($connection ?: $this->getConnectionName());
        $model->fireModelEvent('retrieved', false);

        return $model;
    }

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(static::class, 'node_edges', 'child_id', 'parent_id');
    }

    public function source(): HasOne
    {
        return $this->hasOne(Source::class);
    }

    public function style(): HasOne
    {
        return $this->hasOne(NodeStyle::class);
    }

    /**
     * The ancestors, itself included, that sit directly below a root: the
     * second level of the graph, which the map colours as subgroups. A node
     * with several parent lines, such as a creole, can have several.
     */
    public function subGroups(): BelongsToMany
    {
        return $this->ancestors()->whereExists(fn ($query) => $query
            ->selectRaw('1')
            ->from('node_edges as to_root')
            ->whereColumn('to_root.child_id', 'nodes.id')
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('node_edges as above_root')
                ->whereColumn('above_root.child_id', 'to_root.parent_id')));
    }

    protected static function booted(): void
    {
        $dimension = static::DIMENSION;
        if ($dimension !== null) {
            static::addGlobalScope('dimension', fn (Builder $query) => $query->where('nodes.dimension', $dimension));
        }

        static::saving(function (Node $node) use ($dimension) {
            if ($node->dimension === null && $dimension !== null) {
                $node->dimension = $dimension;
            }
            if ($node->dimension === null) {
                throw new DomainRuleViolation('A node needs a dimension; create it through its dimension\'s subclass.');
            }
            if (! in_array($node->level, $node->dimension->levels(), true)) {
                throw new DomainRuleViolation("A {$node->dimension->value} node cannot have level {$node->level->value}.");
            }
        });
    }
}
