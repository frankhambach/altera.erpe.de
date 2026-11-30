<?php

namespace App\Models;

use App\Enums\Dimension;
use App\Enums\GrammaticalNumber;
use App\Enums\NameKind;
use App\Exceptions\DomainRuleViolation;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One name of one entity, of one kind, in one language. A null `languoidId`
 * is the default English name.
 *
 * `named` is polymorphic and has no foreign key, so deleting an entity leaves
 * its names behind: whoever deletes entities deletes their names too.
 */
class Name extends Model
{
    protected $casts = [
        'kind' => NameKind::class,
        'grammatical_number' => GrammaticalNumber::class,
    ];

    protected $fillable = ['kind', 'languoidId', 'text', 'romanization', 'ipa', 'grammaticalNumber'];

    public function languoid(): BelongsTo
    {
        return $this->belongsTo(Languoid::class);
    }

    public function named(): MorphTo
    {
        return $this->morphTo();
    }

    protected static function booted(): void
    {
        static::saving(function (Name $name) {
            if ($name->languoidId !== null && $name->isDirty('languoid_id')
                && ! Node::query()->whereKey($name->languoidId)->where('dimension', Dimension::Languages)->exists()) {
                throw new DomainRuleViolation("Name '{$name->text}' is given in node {$name->languoidId}, which is not a language.");
            }
        });
    }
}
