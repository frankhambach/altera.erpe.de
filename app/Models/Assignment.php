<?php

namespace App\Models;

use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\NodeLevel;
use App\Exceptions\DomainRuleViolation;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A polity's value in a taxonomy dimension, in a role. The database checks
 * that the dimension is the node's own; the model checks that the node is of a
 * level a polity can hold, so that no polity speaks a language family.
 */
class Assignment extends Model
{
    protected $casts = [
        'dimension' => Dimension::class,
        'role' => AssignmentRole::class,
    ];

    protected $fillable = ['dimension', 'nodeId', 'polityId', 'rank', 'role'];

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
        static::saving(function (Assignment $assignment) {
            if (! $assignment->isDirty(['node_id', 'dimension'])) {
                return;
            }

            $dimension = $assignment->dimension;
            if (! $dimension->isTaxonomy()) {
                throw new DomainRuleViolation("Nothing can be assigned in the {$dimension->value} dimension.");
            }

            /** @var NodeLevel|null $level */
            $level = Node::query()
                ->whereKey($assignment->nodeId)
                ->where('dimension', $dimension)
                ->value('level');
            if ($level === null) {
                throw new DomainRuleViolation("Node {$assignment->nodeId} is not a {$dimension->value} node.");
            }
            if (! in_array($level, $dimension->assignableLevels(), true)) {
                throw new DomainRuleViolation("A polity cannot be assigned a {$level->value} in the {$dimension->value} dimension.");
            }
        });
    }
}
