<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Tests that touch the database run in the application, on a fresh schema.
// The rest of tests/Unit are plain PHPUnit tests and need neither.
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit/Domain', 'Unit/Graph');
