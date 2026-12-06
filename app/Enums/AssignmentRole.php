<?php

namespace App\Enums;

enum AssignmentRole: string
{
    /**
     * The language a union uses between its members. A federation is not drawn,
     * so its language never colours the map; the members' own languages do.
     */
    case LinguaFranca = 'lingua_franca';

    /** The polity's own value: the language spoken there, the script written. */
    case Primary = 'primary';
}
