<?php

namespace App\Support;

use App\Enums\NameKind;
use App\Models\Languoid;
use App\Models\Name;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Names for anything nameable: the everyday name, the official name and the
 * demonym, each in English and optionally in in-universe languages.
 *
 * The readers work on the loaded `names` relation and never query, so eager
 * load `names` wherever they are used. Lazy loading is switched off in this
 * application, so a missing eager load fails loudly instead of running one
 * query per row.
 */
trait HasNames
{
    /**
     * @return array{prefix: ?string, noun: string, adjective: ?string}|null
     *                                                                       null when there is no demonym in `$in`
     */
    public function demonym(?Languoid $in = null): ?array
    {
        $noun = $this->nameOf(NameKind::DemonymNoun, $in);
        if ($noun === null) {
            return null;
        }

        return [
            'prefix' => $this->nameOf(NameKind::DemonymPrefix, $in)?->text,
            'noun' => $noun->text,
            'adjective' => $this->nameOf(NameKind::DemonymAdjective, $in)?->text,
        ];
    }

    /**
     * The name of the given kind in `$in`, or the default English name when
     * `$in` is null.
     */
    public function nameOf(NameKind $kind = NameKind::Short, ?Languoid $in = null): ?Name
    {
        $languoidId = $in?->getKey();

        return $this->names->first(fn (Name $name) => $name->kind === $kind && $name->languoidId === $languoidId);
    }

    public function names(): MorphMany
    {
        return $this->morphMany(Name::class, 'named');
    }

    /** The text of the default short name. */
    public function nameText(): ?string
    {
        return $this->nameOf()?->text;
    }
}
