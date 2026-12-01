<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WorldBuilder;
use Tests\TestCase;

/**
 * The globe's two props, `map` and `polity`, on a world with one polity of
 * every kind, a creole and an isolate.
 */
class ExploreMapTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, int> node or group name => id */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $world = new WorldBuilder();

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

        foreach (compact('north', 'northish', 'osan', 'south', 'southern', 'kreol', 'manit', 'latinic', 'unism', 'osanism') as $name => $node) {
            $this->ids[$name] = $node->id;
        }
    }

    public static function dimensions(): array
    {
        return [
            'federations' => ['/explore/globe'],
            'regions' => ['/explore/globe/with/regions'],
            'languages' => ['/explore/globe/with/languages'],
            'scripts' => ['/explore/globe/with/scripts'],
            'religions' => ['/explore/globe/with/religions'],
            'epidoxies' => ['/explore/globe/with/epidoxies'],
        ];
    }

    public function test_a_creole_belongs_to_a_subgroup_of_each_family(): void
    {
        $map = $this->map('/explore/globe/with/languages');

        $this->assertEqualsCanonicalizing([$this->ids['northish'], $this->ids['southern']], $this->entry($map, 'kreolia')['subGroups']);
        $this->assertArrayNotHasKey('groups', $this->entry($map, 'kreolia'));
        $this->assertSame([$this->ids['northish']], $this->entry($map, 'osa')['subGroups']);
    }

    public function test_a_creole_page_gives_each_parent_its_family(): void
    {
        $languoid = $this->polity('kreolia')['languoid'];

        $this->assertSame('creole', $languoid['type']);
        $this->assertArrayNotHasKey('family', $languoid);
        $this->assertSame(['Osan', 'Southern'], array_column($languoid['parents'], 'name'));
        $this->assertSame(['North', 'South'], array_map(fn (array $parent) => $parent['family']['name'], $languoid['parents']));
        $this->assertSame('Northish', $languoid['parents'][0]['genus']['name']);
        $this->assertArrayNotHasKey('genus', $languoid['parents'][1], 'A lect directly under its family has no genus.');
    }

    public function test_a_creole_parent_that_is_a_group_still_has_its_family(): void
    {
        $parents = collect($this->polity('mixtia')['languoid']['parents'])->keyBy('name');

        $this->assertSame('genus', $parents['Northish']['type']);
        $this->assertSame('North', $parents['Northish']['family']['name']);
        $this->assertArrayNotHasKey('genus', $parents['Northish'], 'A genus is not its own genus.');
    }

    public function test_a_federation_page_names_its_lingua_franca_and_members(): void
    {
        $polity = $this->polity('unia');

        $this->assertSame('federation', $polity['kind']);
        $this->assertSame(['capital-district', 'osa'], $polity['memberSlugs']);
        $this->assertSame(['name' => 'United Isles', 'grammaticalNumber' => 'plural'], $polity['officialName']);
        $this->assertSame('Osan', $polity['languoid']['name']);
        $this->assertSame('lingua_franca', $polity['languoid']['role']);
        $this->assertSame('Latinic', $polity['script']['name']);
    }

    public function test_a_language_with_no_parent_is_coloured_as_its_own_group(): void
    {
        $map = $this->map('/explore/globe/with/languages');

        $this->assertContains($this->ids['manit'], array_column($map['groups'], 'id'));
        $this->assertSame([$this->ids['manit']], $this->entry($map, 'manitia')['groups']);
        $this->assertSame([], $this->entry($map, 'manitia')['subGroups']);
    }

    public function test_a_member_takes_its_placement_from_its_union(): void
    {
        $polity = $this->polity('osa');

        $this->assertSame('codependency', $polity['kind']);
        $this->assertSame('autonomy', $polity['selfRule']);
        $this->assertSame('unia', $polity['parent']['slug']);
        $this->assertSame('United Isles', $polity['parent']['officialName']['name']);
        $this->assertSame('Isles', $polity['geoscheme']['area']['name']['name']);
        $this->assertSame('North Kalmar', $polity['geoscheme']['quarter']['name']['name']);
        $this->assertSame('Kalmar', $polity['geoscheme']['region']['name']['name']);
        $this->assertSame(['sect' => 'Osanism', 'religion' => 'Unism'], $polity['faith']);
        $this->assertSame(['name' => 'Orthodox'], $polity['epidoxy']);

        $map = $this->map('/explore/globe/with/regions');
        $this->assertSame([Polity::where('slug', 'unia')->value('region_id')], $this->entry($map, 'osa')['groups']);
    }

    public function test_a_polity_without_a_language_is_listed_uncoloured(): void
    {
        $map = $this->map('/explore/globe/with/languages');

        $this->assertNull($this->entry($map, 'wilds')['languoid']);
        $this->assertSame([], $this->entry($map, 'wilds')['subGroups']);
        $this->assertNull($this->polity('wilds')['languoid']);
    }

    public function test_a_selected_polity_does_not_rebuild_the_map(): void
    {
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
    }

    public function test_an_unknown_polity_is_not_found(): void
    {
        $this->get('/explore/country/atlantis')->assertNotFound();
    }

    #[DataProvider('dimensions')]
    public function test_every_dimension_speaks_the_same_vocabulary(string $url): void
    {
        $map = $this->map($url);

        foreach ($map['groups'] as $group) {
            $this->assertArrayHasKey('id', $group);
            $this->assertIsString($group['name']);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{6}$/', $group['color']);
            $this->assertIsArray($group['subGroups']);
        }

        // Every drawn polity, and no union: a union is not drawn.
        $this->assertEqualsCanonicalizing(
            ['osa', 'capital-district', 'freeland', 'kreolia', 'mixtia', 'wilds', 'manitia', 'skerry'],
            $this->slugs(array_column($map['polities'], 'id')),
        );
        foreach ($map['polities'] as $polity) {
            $this->assertIsArray($polity['subGroups']);
        }
    }

    public function test_every_kind_has_a_page(): void
    {
        $kinds = [
            'capital-district' => 'archidistrict', 'osa' => 'codependency', 'confed' => 'confederation',
            'skerry' => 'dependency', 'unia' => 'federation', 'kreolia' => 'independency',
            'freeland' => 'interdependency', 'wilds' => 'mandate',
        ];
        $this->assertEqualsCanonicalizing(array_map(fn (PolityKind $kind) => $kind->value, PolityKind::cases()), array_values($kinds));

        foreach ($kinds as $slug => $kind) {
            $polity = $this->polity($slug);
            $this->assertSame($kind, $polity['kind'], $slug);
            $this->assertNotNull($polity['geoscheme']['region'], $slug);
        }

        $this->assertSame('unia', $this->polity('skerry')['parent']['slug']);
        $this->assertSame('Reef', $this->polity('skerry')['geoscheme']['area']['name']['name'], 'A dependency places itself.');
    }

    public function test_federations_group_members_but_not_dependencies(): void
    {
        $map = $this->map('/explore/globe');
        $unia = Polity::where('slug', 'unia')->value('id');

        $this->assertSame('federations', $map['dimension']);
        $this->assertSame(['Confed', 'Unia'], collect($map['groups'])->pluck('name')->sort()->values()->all());
        $this->assertSame([$unia], $this->entry($map, 'osa')['groups']);
        $this->assertSame([], $this->entry($map, 'skerry')['groups']);
    }

    public function test_group_colours_are_stored_or_derived(): void
    {
        $languages = collect($this->map('/explore/globe/with/languages')['groups'])->keyBy('name');
        $this->assertSame('aa0000', $languages['North']['color']);
        $this->assertSame(substr(md5('South'), 0, 6), $languages['South']['color']);

        $regions = collect($this->map('/explore/globe/with/regions')['groups'])->keyBy('name');
        $this->assertSame('123456', $regions['Kalmar']['color']);
        $this->assertSame([['id' => $regions['Kalmar']['subGroups'][0]['id'], 'name' => 'Isles', 'quarterName' => 'North Kalmar']], $regions['Kalmar']['subGroups']);
    }

    public function test_the_tooltip_extras_of_each_dimension(): void
    {
        $languages = $this->map('/explore/globe/with/languages');
        $this->assertSame(['id' => $this->ids['osan'], 'slug' => 'osan', 'name' => 'Osan', 'code' => null], $this->entry($languages, 'osa')['languoid']);
        $this->assertSame('Latinic', $this->entry($languages, 'osa')['script']);

        $scripts = collect($this->map('/explore/globe/with/scripts')['groups'])->keyBy('name');
        $this->assertSame('latn', $scripts['Latinic']['code']);
        $this->assertSame('alphabet', $scripts['Latinic']['type']);

        $religions = $this->map('/explore/globe/with/religions');
        $this->assertSame([$this->ids['osanism']], $this->entry($religions, 'osa')['subGroups']);
        $this->assertSame('Orthodox', $this->entry($religions, 'osa')['epidoxy']);
    }

    /** The map entry of the polity with `$slug`. */
    private function entry(array $map, string $slug): array
    {
        $id = Polity::where('slug', $slug)->value('id');

        return collect($map['polities'])->firstWhere('id', $id) ?? $this->fail("$slug is not on the map.");
    }

    private function map(string $url): array
    {
        return $this->props($this->get($url))['map'];
    }

    private function polity(string $slug): array
    {
        return $this->props($this->get("/explore/country/$slug"))['polity'];
    }

    private function props(TestResponse $response): array
    {
        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    /** @return string[] */
    private function slugs(array $ids): array
    {
        return Polity::whereIn('id', $ids)->pluck('slug')->all();
    }
}
