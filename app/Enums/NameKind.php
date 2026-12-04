<?php

namespace App\Enums;

enum NameKind: string
{
    /** The people as an adjective: "Kalmarian". */
    case DemonymAdjective = 'demonym_adjective';

    /** The people as a noun: "Kalmarians". */
    case DemonymNoun = 'demonym_noun';

    /** The combining form, as in compounds: "Belgo-" in "Belgo-Kalmarian". */
    case DemonymPrefix = 'demonym_prefix';

    /** The long, formal name: "the Kalmarian Commonwealth". */
    case Official = 'official';

    /** The everyday name: "Kalmaria". */
    case Short = 'short';
}
