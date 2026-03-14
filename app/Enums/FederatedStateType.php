<?php

namespace App\Enums;

enum FederatedStateType: string
{
    case Archidistrict = 'archidistrict';
    case Codependency = 'codependency';
    case Interdependency = 'interdependency';
}
