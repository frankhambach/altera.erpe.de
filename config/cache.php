<?php

return [

    // The application has no cache table, so fall back to files rather
    // than to the framework's database store.
    'default' => env('CACHE_STORE', 'file'),

];
