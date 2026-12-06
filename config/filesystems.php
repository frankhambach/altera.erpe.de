<?php

return [

    // Keep the local disk where it was and do not serve it: Laravel's
    // default would add a /storage/{path} route, which would answer for
    // files missing from the public storage link.
    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            'throw' => false,
        ],
    ],

];
