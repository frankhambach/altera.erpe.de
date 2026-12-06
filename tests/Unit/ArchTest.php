<?php

use App\Models\Model;
use App\Models\User;

arch('models extend the camel-casing base model')
    ->expect('App\Models')
    ->toExtend(Model::class)
    ->ignoring([Model::class, User::class]);

arch('enums are backed by strings')
    ->expect('App\Enums')
    ->toBeStringBackedEnums();

arch('no debugging calls are left behind')
    ->expect(['dd', 'ddd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('env() is read only in config')
    ->expect('env')
    ->not->toBeUsedIn(['App', 'Database', 'Tests']);
