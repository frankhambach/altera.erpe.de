# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A site about Altera, a fictional world. Its main feature is `/explore/globe`: a D3 orthographic globe of ~1,570 territories, rendered as SVG inside React, which can be coloured by different "aspects" (countries, regions, languages, scripts) and drilled into for per-country detail.

Laravel 10 + Inertia + React 17, built with Vite 3. Client-rendered only — there is no Inertia SSR entry point. MySQL, with `matanyadaev/laravel-eloquent-spatial` for territory geometry.

The stock Laravel README carries no project-specific information.

## Commands

```bash
php artisan serve          # backend, :8000
npm run dev                # Vite dev server with HMR — both are needed
npm run build              # production bundle

npm test                   # Vitest, single run
npm run test:watch
npx vitest run resources/js/lib/map           # one directory
npx vitest run -t "refuses coarse geometry"   # one test by name

php artisan test                              # PHPUnit (Unit + Feature suites)
php artisan test --filter=AuthenticationTest
```

Both suites pass. The PHP side is thin, though: it is the stock Breeze auth tests plus a placeholder unit test, and nothing covers the importers, the models or `MapController`. `UserFactory` is the only model factory, so a new Feature test has to build its own fixtures.

There is no linter configured. The Vite build does **not** catch undefined identifiers, so a deleted function with a surviving call site builds cleanly and throws at runtime. A one-off sweep catches it without adding a dependency:

```bash
npx eslint@8 --no-eslintrc --no-ignore --ext .js,.jsx --parser-options=ecmaVersion:2023,sourceType:module,ecmaFeatures:{jsx:true} --env browser,es2021 --rule '{"no-undef":"error"}' resources/js
```

Existing `no-undef` hits for `route` are not bugs — that is Ziggy's runtime global.

### Importing world data

Content arrives as spreadsheets and GeoJSON, not fixtures or seeders:

```bash
php artisan import:countries {spreadsheet} --officialNames= --representations=
php artisan import:languoids {spreadsheet} --dialects=
php artisan import:scripts {spreadsheet}
php artisan import:religions {spreadsheet}
php artisan import:flags {spreadsheet} --directory= --svgCleanerPath=
php artisan import:geometries {geoJson...} --resolution=low|medium|high
php artisan remove:geometries
```

`import:geometries` is also the build step for the map's client-side geometry: it writes `storage/app/public/geojson/territories.d3.<resolution>.geojson`, served to the browser from `/storage/geojson/`.

## Architecture

### The aspect abstraction is the centre of the design

`MapController::getMap()` takes four structurally unrelated domains — federal states, language families, regions, scripts — and reshapes each into the **same** vocabulary:

```
groups[]    { id, name, color, subGroups[] }
cultures[]  { id, groups[], subGroups[], ... }
```

Everything downstream is aspect-agnostic as a result. The colour generation, the class names, the hover highlighting and the globe itself only know about groups and subgroups; they never learn what a group *is*.

Adding an aspect therefore means: a `case` in `getMap()`, an entry in `resources/js/lib/map/aspects.js`, a block in `Tooltip.jsx`, and the route whitelists in `routes/web.php`. `religions` exists everywhere except the switcher, and is marked `available: false` in `aspects.js` rather than commented out.

### Inertia props are closures on purpose

Both props in `MapController` are closures:

```php
'map' => fn () => $this->getMap($aspect),
'country' => fn () => $this->getCountry($countrySlug),
```

Selecting a country requests `only: ["country"]`, so the expensive `getMap()` query is skipped entirely. Making either prop a plain value would silently run both on every country click. The frontend's `preserveState: true` also keeps the `Globe` component — and therefore the whole D3 scene and camera — alive across these visits.

### camelCase props, snake_case columns

Eloquent models extend `App\Models\Model`, which uses Eloquence's `CamelCasing`. Attributes are accessed and serialised in camelCase (`stateType`, `subGroups`, `federatedState`) while the columns stay snake_case. Raw `DB::table()` queries, which `getMap()` uses heavily for speed, bypass this — hence the manual `'subGroups' => ...` keys there.

There is a second, unused `CamelCasing` trait in `app/Support`; the base model uses the Eloquence one.

### The map frontend: three owners, one DOM

`resources/js/Components/Globe.jsx` is an orchestrator (~310 lines). The real work is split by *who owns what*:

- **React** owns the DOM outside `<svg>`, the props, and the tooltip's content.
- **`lib/globe/GlobeScene.js`** owns everything inside `<svg>` — layers, joins, culling, the render pass. It is constructed **once** and updated through `setData`. Do not reintroduce create-and-update-in-one-pass; that is what previously forced per-layer existence guards, a DOM probe for "is this the first run", and four props mirrored into refs.
- **`lib/globe/Camera.js`** owns rotation, zoom, drag, inertia and the focus animations. This state is deliberately *not* React state — it changes up to once per frame. One object owns all motion so `stop()` can genuinely stop it.

The scene reaches React handlers through `getHandlers()` at call time (a single `useLatestRef`), which is why listeners bound once on `enter` still see current props.

Layers are appended in fixed paint order and never reordered:
`circle.background · g.graticules · g.territories · g.current-territories · g.labels · defs · circle.shadow`

### Colouring is generated CSS, not D3 attribute writes

`Pages/ExploreMap.jsx` renders no map. It generates two stylesheets from the group colours (`lib/map/styles/`) and a set of SVG stripe `<pattern>` definitions for territories belonging to several groups at once.

Highlighting is then one class mutation: territories carry `g<id>`/`sg<id>` classes, and the scene sets `active-g<id>`/`active-sg<id>` on the `<svg>`. The browser recolours hundreds of paths in one style recalculation, with no React render and no D3 loop.

**React must never render a `className` onto that `<svg>`.** The scene owns the attribute outright, including `active-g-all` from the "show all groups" switch. They have to share one element because the generated stylesheet matches compound selectors such as `.active-g-all.active-sg139`.

### Geometry loading and culling

`hooks/useTerritories.js` requests the low- and medium-resolution files in parallel. Responses can arrive in either order, so a resolution gate only ever lets *finer* geometry through — otherwise the smaller coarse file routinely wins on a warm cache and the globe stays blocky. Features and their bounding caps live in one piece of state; React 17 does not batch updates from promise callbacks, so two setters would render once with mismatched data.

Each feature gets a precomputed spherical cap (`lib/geo/featureBounds.js`). `lib/globe/culling.js` rejects most of the world with a dot product, which is what makes redrawing at 60fps affordable. Labels are culled with an extra margin so they do not appear distorted on the rim.

`getBaseScale()` measures the **window**, not the map container, deliberately: the globe keeps its size when the container shrinks to 34vh for the detail panel.

## Things that will bite you

- **d3-geo polygon winding.** A ring wound the wrong way is still a valid polygon — it means the whole sphere *minus* that shape, and silently yields a centroid on the far side and a bounding box covering the viewport. `import:geometries` rewinds on import; test fixtures must be wound correctly by hand.
- **Vitest is pinned to 0.34.** Later versions require Vite 5. `vitest.config.js` is kept separate from `vite.config.js` so the Laravel plugin is not loaded to run tests, and declares the `@` alias that plugin normally supplies.
- **React 17**, not 18. No automatic batching outside React event handlers — D3 listeners calling `setState` are not batched.
- **Vite HMR can serve a stale module** after an edit, and the browser console buffer survives reloads. When verifying a change in the browser, hard reload and confirm behaviour against the DOM rather than trusting the log.
- **Line endings.** `core.autocrlf=true` with mixed CRLF/LF files means a file can show as modified in `git status` with an empty `git diff`. It stages as no change.
- `Almanach.jsx` emits two pre-existing React warnings (a missing `key`, and `<tr>` outside `<tbody>`).
