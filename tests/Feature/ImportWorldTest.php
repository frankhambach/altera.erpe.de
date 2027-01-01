<?php

use App\Models\Polity;
use Illuminate\Testing\PendingCommand;
use Tests\Support\WorldBuilder;

// The steps themselves need the real spreadsheets. What is tested here is that
// a manifest that cannot be imported is refused before the old world is gone.

beforeEach(function () {
    (new WorldBuilder)->region('Kalmar')->area('Isles')->independency('Osa');
});

afterEach(fn () => expect(Polity::query()->count())->toBe(1));

test('a manifest without a section is refused', function () {
    $manifest = completeManifest();
    unset($manifest['topology'], $manifest['flags']);

    importWorld($manifest)->expectsOutput('The manifest has no flags, topology section.')->assertFailed()->execute();
});

test('a manifest without a resolution is refused', function () {
    $manifest = completeManifest();
    unset($manifest['topology']['high'], $manifest['topology']['low']);

    importWorld($manifest)
        ->expectsOutput("The section 'topology' of the manifest names no high, low.")
        ->assertFailed()->execute();
});

test('a manifest without a spreadsheet is refused', function () {
    $manifest = completeManifest();
    $manifest['scripts'] = [];

    importWorld($manifest)
        ->expectsOutput("The section 'scripts' of the manifest names no spreadsheet.")
        ->assertFailed()->execute();
});

function completeManifest(): array
{
    return [
        ...array_fill_keys(['polities', 'languoids', 'scripts', 'religions', 'flags'], ['spreadsheet' => 'missing.xlsx']),
        'topology' => array_fill_keys(['full', 'high', 'medium', 'low'], 'missing.topojson'),
    ];
}

/** Runs the import with a manifest, which only exists while it runs. */
function importWorld(array $manifest): PendingCommand
{
    $path = tempnam(sys_get_temp_dir(), 'manifest');
    file_put_contents($path, json_encode($manifest));
    test()->beforeApplicationDestroyed(fn () => unlink($path));

    return test()->artisan('import:world', ['manifest' => $path]);
}
