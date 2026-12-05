<?php

use App\Enums\GrammaticalNumber;
use App\Enums\PolityKind;
use App\Enums\ScriptCase;
use App\Enums\ScriptFitting;
use App\Enums\ScriptFlow;
use App\Enums\ScriptFormat;
use App\Enums\ScriptHorizontalOrientation;
use App\Enums\ScriptType;
use App\Enums\ScriptVerticalOrientation;
use App\Http\Middleware\HandleInertiaRequests;
use App\Map\DimensionMap;
use App\Models\Polity;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Tests\Support\WorldBuilder;

// The globe's two props, `map` and `polity`, on a world with one polity of
// every kind, a creole and an isolate.

beforeEach(function () {
    $this->withoutVite();

    $world = new WorldBuilder;

    $north = $world->group('North', color: 'aa0000');
    $northish = $world->group('Northish', [$north]);
    $osan = $world->language('Osan', [$northish]);
    $south = $world->group('South');
    $southern = $world->language('Southern', [$south]);
    $kreol = $world->language('Kreol', [$osan, $southern]);
    $mixta = $world->language('Mixta', [$northish, $southern]);
    $manit = $world->language('Manit');
    $latinic = $world->script('Latinic', [
        'code' => 'ltn', 'type' => ScriptType::Alphabet, 'case' => ScriptCase::Bicameral, 'fitting' => ScriptFitting::Continual,
        'flow' => ScriptFlow::Linear, 'format' => ScriptFormat::Columns, 'horizontalOrientation' => ScriptHorizontalOrientation::LeftToRight,
        'verticalOrientation' => ScriptVerticalOrientation::Downwards,
    ]);
    $latinic->source()->create(['name' => 'Latin'])->scriptSource()->create(['isoCode' => 'latn']);
    $unism = $world->religion('Unism');
    $osanism = $world->sect('Osanism', $unism);
    $orthodox = $world->epidoxy('Orthodox');

    $world->region('Kalmar', color: '123456')->area('Isles', quarter: 'North Kalmar')
        ->federation('Unia', code: 'UNI', attributes: ['capital' => 'Unity', 'areaKm2' => 300_000, 'population' => 9_000_000])
        ->officially('United Isles', GrammaticalNumber::Plural)->speaks($osan)->writes($latinic)
        ->member('Osa', code: 'OS', attributes: ['areaKm2' => 1_000, 'population' => 500_000])
        ->speaks($osan)->writes($latinic)->follows($osanism)->holds($orthodox)
        ->member('Capital District', PolityKind::Archidistrict, code: 'CD')->speaks($osan);
    $unia = Polity::where('slug', 'unia')->firstOrFail();
    $world->confederation('Confed', code: 'CON')
        ->member('Freeland', PolityKind::Interdependency, code: 'FR')->speaks($kreol);

    $world->region('Pelag')->area('Reef')
        ->independency('Kreolia', code: 'KRE')->speaks($kreol)->writes($latinic)
        ->independency('Mixtia', code: 'MIX')->speaks($mixta)
        ->mandate('Wilds', code: 'WIL')
        ->independency('Manitia', code: 'MAN')->speaks($manit)
        ->dependency('Skerry', of: $unia, code: 'SK')->speaks($southern);

    $world->rebuildGraphs();

    $this->ids = [];
    foreach (compact('north', 'northish', 'osan', 'south', 'southern', 'kreol', 'manit', 'latinic', 'unism', 'osanism') as $name => $node) {
        $this->ids[$name] = $node->id;
    }
});

dataset('dimensions', [
    'federations' => ['/explore/globe'],
    'regions' => ['/explore/globe/with/regions'],
    'languages' => ['/explore/globe/with/languages'],
    'scripts' => ['/explore/globe/with/scripts'],
    'religions' => ['/explore/globe/with/religions'],
    'epidoxies' => ['/explore/globe/with/epidoxies'],
]);

test('a creole belongs to a subgroup of each family', function () {
    $map = globeMap('/explore/globe/with/languages');

    $this->assertEqualsCanonicalizing([$this->ids['northish'], $this->ids['southern']], mapEntry($map, 'kreolia')['subGroups']);
    $this->assertArrayNotHasKey('groups', mapEntry($map, 'kreolia'));
    $this->assertSame([$this->ids['northish']], mapEntry($map, 'osa')['subGroups']);
});

test('a creole page gives each parent its family', function () {
    $languoid = polityPage('kreolia')['languoid'];

    $this->assertSame('creole', $languoid['type']);
    $this->assertArrayNotHasKey('family', $languoid);
    $this->assertSame(['Osan', 'Southern'], array_column($languoid['parents'], 'name'));
    $this->assertSame(['North', 'South'], array_map(fn (array $parent) => $parent['family']['name'], $languoid['parents']));
    $this->assertSame('Northish', $languoid['parents'][0]['genus']['name']);
    $this->assertArrayNotHasKey('genus', $languoid['parents'][1], 'A lect directly under its family has no genus.');
});

test('a creole parent that is a group still has its family', function () {
    $parents = collect(polityPage('mixtia')['languoid']['parents'])->keyBy('name');

    $this->assertSame('genus', $parents['Northish']['type']);
    $this->assertSame('North', $parents['Northish']['family']['name']);
    $this->assertArrayNotHasKey('genus', $parents['Northish'], 'A genus is not its own genus.');
});

test('a federation page names its lingua franca and members', function () {
    $polity = polityPage('unia');

    $this->assertSame('federation', $polity['kind']);
    $this->assertSame(['capital-district', 'osa'], $polity['memberSlugs']);
    $this->assertSame(['name' => 'United Isles', 'grammaticalNumber' => 'plural'], $polity['officialName']);
    $this->assertSame('Osan', $polity['languoid']['name']);
    $this->assertSame('lingua_franca', $polity['languoid']['role']);
    $this->assertSame('Latinic', $polity['script']['name']);
});

test('a language with no parent is coloured as its own group', function () {
    $map = globeMap('/explore/globe/with/languages');

    $this->assertContains($this->ids['manit'], array_column($map['groups'], 'id'));
    $this->assertSame([$this->ids['manit']], mapEntry($map, 'manitia')['groups']);
    $this->assertSame([], mapEntry($map, 'manitia')['subGroups']);
});

test('a member takes its placement from its union', function () {
    $polity = polityPage('osa');

    $this->assertSame('codependency', $polity['kind']);
    $this->assertSame('autonomy', $polity['selfRule']);
    $this->assertSame('unia', $polity['parent']['slug']);
    $this->assertSame('United Isles', $polity['parent']['officialName']['name']);
    $this->assertSame('Isles', $polity['geoscheme']['area']['name']['name']);
    $this->assertSame('North Kalmar', $polity['geoscheme']['quarter']['name']['name']);
    $this->assertSame('Kalmar', $polity['geoscheme']['region']['name']['name']);
    $this->assertSame(['sect' => 'Osanism', 'religion' => 'Unism'], $polity['faith']);
    $this->assertSame(['name' => 'Orthodox'], $polity['epidoxy']);

    $map = globeMap('/explore/globe/with/regions');
    $this->assertSame([Polity::where('slug', 'unia')->value('region_id')], mapEntry($map, 'osa')['groups']);
});

test('a polity without a language is listed uncoloured', function () {
    $map = globeMap('/explore/globe/with/languages');

    $this->assertNull(mapEntry($map, 'wilds')['languoid']);
    $this->assertSame([], mapEntry($map, 'wilds')['subGroups']);
    $this->assertNull(polityPage('wilds')['languoid']);
});

test('a selected polity does not rebuild the map', function () {
    $this->mock(DimensionMap::class)->shouldNotReceive('build');

    $response = $this->get('/explore/country/osa', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')),
        'X-Inertia-Partial-Component' => 'ExploreMap',
        'X-Inertia-Partial-Data' => 'polity',
    ]);

    $response->assertOk();
    $this->assertSame(['polity'], array_keys(array_diff_key($response->json('props'), array_flip(['errors', 'auth', 'ziggy']))));
    $this->assertSame('osa', $response->json('props.polity.slug'));
});

test('an unknown polity is not found', function () {
    $this->get('/explore/country/atlantis')->assertNotFound();
});

test('every dimension speaks the same vocabulary', function (string $url) {
    $map = globeMap($url);

    foreach ($map['groups'] as $group) {
        $this->assertArrayHasKey('id', $group);
        $this->assertIsString($group['name']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{6}$/', $group['color']);
        $this->assertIsArray($group['subGroups']);
    }

    // Every drawn polity, and no union: a union is not drawn.
    $this->assertEqualsCanonicalizing(
        ['osa', 'capital-district', 'freeland', 'kreolia', 'mixtia', 'wilds', 'manitia', 'skerry'],
        politySlugs(array_column($map['polities'], 'id')),
    );
    foreach ($map['polities'] as $polity) {
        $this->assertIsArray($polity['subGroups']);
    }
})->with('dimensions');

test('every kind has a page', function () {
    $kinds = [
        'capital-district' => 'archidistrict', 'osa' => 'codependency', 'confed' => 'confederation',
        'skerry' => 'dependency', 'unia' => 'federation', 'kreolia' => 'independency',
        'freeland' => 'interdependency', 'wilds' => 'mandate',
    ];
    $this->assertEqualsCanonicalizing(array_map(fn (PolityKind $kind) => $kind->value, PolityKind::cases()), array_values($kinds));

    foreach ($kinds as $slug => $kind) {
        $polity = polityPage($slug);
        $this->assertSame($kind, $polity['kind'], $slug);
        $this->assertNotNull($polity['geoscheme']['region'], $slug);
    }

    $this->assertSame('unia', polityPage('skerry')['parent']['slug']);
    $this->assertSame('Reef', polityPage('skerry')['geoscheme']['area']['name']['name'], 'A dependency places itself.');
});

test('federations group members but not dependencies', function () {
    $map = globeMap('/explore/globe');
    $unia = Polity::where('slug', 'unia')->value('id');

    $this->assertSame('federations', $map['dimension']);
    $this->assertSame(['Confed', 'Unia'], collect($map['groups'])->pluck('name')->sort()->values()->all());
    $this->assertSame([$unia], mapEntry($map, 'osa')['groups']);
    $this->assertSame([], mapEntry($map, 'skerry')['groups']);
});

test('group colours are stored or derived', function () {
    $languages = collect(globeMap('/explore/globe/with/languages')['groups'])->keyBy('name');
    $this->assertSame('aa0000', $languages['North']['color']);
    $this->assertSame(substr(md5('South'), 0, 6), $languages['South']['color']);

    $regions = collect(globeMap('/explore/globe/with/regions')['groups'])->keyBy('name');
    $this->assertSame('123456', $regions['Kalmar']['color']);
    $this->assertSame([['id' => $regions['Kalmar']['subGroups'][0]['id'], 'name' => 'Isles', 'quarterName' => 'North Kalmar']], $regions['Kalmar']['subGroups']);
});

test('the tooltip extras of each dimension', function () {
    $languages = globeMap('/explore/globe/with/languages');
    $this->assertSame(['id' => $this->ids['osan'], 'slug' => 'osan', 'name' => 'Osan', 'code' => null], mapEntry($languages, 'osa')['languoid']);
    $this->assertSame('Latinic', mapEntry($languages, 'osa')['script']);

    $scripts = collect(globeMap('/explore/globe/with/scripts')['groups'])->keyBy('name');
    $this->assertSame('latn', $scripts['Latinic']['code']);
    $this->assertSame('alphabet', $scripts['Latinic']['type']);

    $religions = globeMap('/explore/globe/with/religions');
    $this->assertSame([$this->ids['osanism']], mapEntry($religions, 'osa')['subGroups']);
    $this->assertSame('Orthodox', mapEntry($religions, 'osa')['epidoxy']);
});

/** The map entry of the polity with `$slug`. */
function mapEntry(array $map, string $slug): array
{
    $id = Polity::where('slug', $slug)->value('id');

    return collect($map['polities'])->firstWhere('id', $id) ?? test()->fail("$slug is not on the map.");
}

function globeMap(string $url): array
{
    return inertiaProps(test()->get($url))['map'];
}

function polityPage(string $slug): array
{
    return inertiaProps(test()->get("/explore/country/$slug"))['polity'];
}

function inertiaProps(TestResponse $response): array
{
    $response->assertOk();

    return $response->viewData('page')['props'];
}

/** @return string[] */
function politySlugs(array $ids): array
{
    return Polity::whereIn('id', $ids)->pluck('slug')->all();
}
