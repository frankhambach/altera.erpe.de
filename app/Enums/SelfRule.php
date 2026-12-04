<?php

namespace App\Enums;

/**
 * How far a polity governs itself. Every polity kind implies exactly one
 * degree, so it is derived from the kind and never stored.
 */
enum SelfRule: string
{
    /** Non-sovereign self-government. */
    case Autonomy = 'autonomy';

    /** Sovereign self-government. */
    case Sovereignty = 'sovereignty';

    /** Limited self-government. */
    case Territory = 'territory';
}
