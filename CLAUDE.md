# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A site about Altera, a fictional world. Its main feature is `/explore/globe`: a D3 orthographic globe of ~1,570 polities, rendered as SVG inside React, which can be coloured by different dimensions (federations, regions, languages, scripts) and drilled into for per-polity detail.

Laravel 13 on PHP 8.5, with Inertia 3 + React 19, built with Vite 8 into `public/build`. Laravel resolves assets through `public/build/manifest.json`, and Inertia hashes the same file into its asset version, so a deployment must ship it. Tailwind 4 is configured in `resources/css/app.css`; there is no Tailwind or PostCSS config file. Client-rendered only — there is no Inertia SSR entry point. MariaDB 11.8; the map is stored in it as a topology, not in spatial columns. Locally, PHP comes from Laravel Herd and MariaDB from its own installer.

## Commands

```bash
php artisan serve          # backend, :8000
npm run dev                # Vite dev server with HMR — both are needed
npm run build              # production bundle

npm test                   # Vitest, single run
npm run test:watch
npx vitest run resources/js/lib/map           # one directory
npx vitest run -t "refuses coarse geometry"   # one test by name

composer test                                 # Pest (Unit + Feature suites)
composer test -- --filter="kind table"        # one test by name
vendor/bin/pest tests/Unit/Domain             # one directory

composer lint                                 # Pint, rewrites in place
composer lint:test                            # Pint, report only
```

Both suites pass. Pest runs on MariaDB, not SQLite: the closure and the domain's CHECK constraints need it, so the tests need an `altera_testing` database to exist (host and credentials from `.env`). They cover the domain rules, the node graph and both map props; nothing covers the importers yet. There are no model factories besides `UserFactory`: build fixtures with `tests/Support/WorldBuilder`.

Vitest has two projects. Most of the client is pure and runs under `node`; files named `*.dom.test.js` run under `jsdom`. `vitest.config.js` is kept separate from `vite.config.js` so the Laravel plugin is not loaded to run tests, and declares the `@` alias that plugin normally supplies. It also sets `deps.interopDefault: false`, so a default import of a CommonJS package is the whole `module.exports`, as in the build (see `lib/map/styles/colors.js`).

`tests/Pest.php` runs `Feature`, `Unit/Domain` and `Unit/Graph` in the application with `RefreshDatabase`; the rest of `tests/Unit` are plain tests that boot nothing. A test file's helpers are file-level functions, and every function in the suite shares one global namespace, so their names must be unique across files (`globeMap()`, `languoidNamed()`). Inside a helper, `test()` is the running test case. `tests/Unit/ArchTest.php` holds the architecture rules: models extend `App\Models\Model`, enums are string-backed, no debugging calls, `env()` only in `config/`.

PHP is formatted with Pint (`pint.json`); there is no JavaScript linter configured. The Vite build does **not** catch undefined identifiers, so a deleted function with a surviving call site builds cleanly and throws at runtime. A one-off sweep catches it without adding a dependency:

```bash
npx eslint@8 --no-eslintrc --no-ignore --ext .js,.jsx --parser-options=ecmaVersion:2023,sourceType:module,ecmaFeatures:{jsx:true} --env browser,es2021 --rule '{"no-undef":"error"}' resources/js
```

Existing `no-undef` hits for `route` are not bugs — that is Ziggy's runtime global.

### Importing world data

Content arrives as spreadsheets and TopoJSON, not fixtures or seeders. Import everything at once from a JSON manifest naming the files (the format is in `ImportWorld`'s docblock):

```bash
php artisan import:world {manifest.json}
```

The steps it runs can also be run alone, in this order:

```bash
php artisan import:polities {spreadsheet} --officialNames= --representations=
php artisan import:languoids {spreadsheet} --dialects=
php artisan import:scripts {spreadsheet}
php artisan import:religions {spreadsheet}
php artisan import:flags {spreadsheet} --directory= --svgCleanerPath=
php artisan import:topology {full} --high= --medium= --low=
```

The globe loads its geometry from `storage/app/public/geojson/polities.d3.<resolution>.geojson`, served from `/storage/geojson/`. Nothing in the code writes these files. They carry polity ids, so a reimport of the polities leaves them outdated and the globe broken.

`import:topology` reads the map, one topology in four resolutions, into `arcs` and `shapes`, derives the `borders` between polities, calculates their areas and reports gaps in the source data. It takes about 20 seconds and close to a gigabyte of memory.

### Checking parity between two builds

`php artisan snapshot:map {dir}` writes the map and detail props of every drawn polity and a copy of the GeoJSON; `node tests/parity/normalize.mjs {snapshot} {out}` replaces ids by slugs and sorts, so two snapshots can be diffed. A full snapshot takes about 2½ minutes. Use it before and after a change to an importer or to the payloads.

### Deploying

Every push to `main` runs the Build workflow, `.github/workflows/build.yml`: the tests, then Deployer (`deploy.php`, the Laravel recipe) onto an Ionos webspace; a pull request to `main` runs only the tests. Composer and Vite run in CI and the result is uploaded with rsync; the server builds nothing and does not talk to GitHub. The build runs in a job of its own, because only the Deploy job may hold the SSH key, and the workflow's actions are pinned to commit SHAs that Dependabot updates: keep both when changing the workflow. Deployer is also a dev dependency for running `rollback`, `deploy:unlock` and `releases` locally against the SSH alias `altera`; `dep deploy` refuses to run outside CI. World data is not deployed: the database and `storage/app/public` are transferred by hand after a reimport. [`DEPLOYMENT.md`](DEPLOYMENT.md) has the server and GitHub setup.

## Architecture

### Application structure

The slim structure Laravel 11 introduced: `bootstrap/app.php` configures routing and middleware (it appends `HandleInertiaRequests` to the `web` group), `bootstrap/providers.php` lists the one provider, `AppServiceProvider`, which enforces the morph map and forbids lazy loading. There are no kernels and no exception handler; Artisan commands are discovered in `app/Console/Commands`.

`config/` holds only what differs from the framework's defaults: the password reset table (`auth.php`), a file cache rather than a database one (`cache.php`), the `mariadb` connection as default (`database.php`) and a local disk that is not served (`filesystems.php`). Any other setting comes from `vendor/laravel/framework/config`, under the environment variable names Laravel uses there (`CACHE_STORE`, not `CACHE_DRIVER`).

### Domain model

[`DOMAIN.md`](DOMAIN.md) is the canonical description — in-universe meaning, every kind and enum, and what the model cannot yet express. The shape, in brief:

**A polity is anything that governs a patch of the map**, in one table: `Polity` with a `PolityKind` — independency, mandate, federation, confederation, the three member kinds (codependency, interdependency, archidistrict) and dependency. Members and dependencies have a `parent_id`. The kind determines the self-rule (derived, never stored), the allowed parent kinds, and the placement: a member takes its area and region from its union; every other kind, a dependency included, places itself.

**Unions are not drawn.** Federations and confederations are the only non-atomic kinds (`PolityKind::isAtomic()`): their land is their members'. Only atomic polities have shapes, and only they appear on the globe. A union still has names, a flag and assignments; its language is a `lingua_franca`, not a `primary`.

**The geoscheme is landmass → continent → region → quarter → area → polity.** `quarter` is the one nullable link: a few areas span regions, so they have no quarter and their polities each carry their own region. That is why `polities` stores both `area_id` and `region_id`.

**Taxonomies are graphs of nodes.** Languages, scripts, religions and epidoxies share `nodes` and `node_edges`, scoped by subclasses (`Languoid`, `Script`, `Faith`, `Epidoxy`). `node_edges` is the source of truth; `NodeGraph::rebuild()` derives the closure `node_ancestors` and the cached `nodes.kind` (family, genus, branch, lect, dialect, creole). Creoles have several parents, so anything about families or genera goes through the closure.

**Assignments link the two.** An `Assignment` gives a polity a node of one dimension in a role. A composite foreign key keeps the node in its dimension; the model keeps the level assignable (a language, not a family; a sect, not a religion).

**The map is a topology.** `arcs` holds each stretch of border or shore once, in four resolutions, and a `Shape` lists the arcs that outline a polity's land, sea or lakes. `App\Support\Topology` reads the source files, assembles arcs into rings, merges shapes by cancelling the arcs they share, finds borders in those same arcs, and measures both. A `Border` is stored twice, once from each side. Rings are stored in the direction d3 expects.

**Names are one morph table for everything.** `names` holds the short name, official name and three demonym forms of polities, geoscheme levels and nodes, each with a grammatical number, optionally in an in-universe language. Nothing has a `name` column, so name-based lookup runs backwards; the importers use `PolityDirectory`.

**Nodes carry a `Source` pointing back at our world** — Glottolog/ISO/Linguasphere codes and an endangerment status for languages, ISO 15924 for scripts, a Wikidata id for any. That bridge is the point of the project: the fictional map is a way to see real languages a political map hides.

### The dimension abstraction is the centre of the design

`App\Map\DimensionMap` takes six structurally unrelated classifications — unions, regions and four taxonomies — and reshapes each into the **same** vocabulary:

```
groups[]    { id, name, color, subGroups[] }
polities[]  { id, groups[], subGroups[], ... }
```

Everything downstream is dimension-agnostic as a result. The colour generation, the class names, the hover highlighting and the globe itself only know about groups and subgroups; they never learn what a group *is*. The four taxonomies share one code path, `taxonomy()`, with a small decorator per dimension for what its tooltip reads.

Adding a dimension therefore means: a `Dimension` case with its levels, an importer that creates its nodes, edges and assignments, a decorator in `DimensionMap`, an entry in `resources/js/lib/map/dimensions.js` and a block in `Tooltip.jsx`. The routes follow from the enum. `religions` exists everywhere except the switcher, and is marked `available: false` in `dimensions.js`; `epidoxies` works on the server and is not listed there yet.

The default view's value is `federations`; its switcher label stays "Countries". UI copy is editorial and need not use the code's words.

### Inertia props are closures on purpose

Both props in `MapController` are closures:

```php
'map' => fn () => $this->getMap($dimension),
'polity' => fn () => (new PolityDetail)->build($politySlug),
```

Selecting a polity requests `only: ["polity"]`, so the expensive map query is skipped entirely; `ExploreMapTest` asserts it. Making either prop a plain value would silently run both on every click. The frontend's `preserveState: true` also keeps the `Globe` component — and therefore the whole D3 scene and camera — alive across these visits.

The URL stays `/explore/country/{slug}` for every kind of polity; only the identifiers in code were renamed.

### camelCase props, snake_case columns

Eloquent models extend `App\Models\Model`, which uses Eloquence's `HasCamelCasing`. Attributes are accessed and serialised in camelCase (`parentId`, `areaKm2`, `grammaticalNumber`) while the columns stay snake_case. Raw `DB::table()` queries, which `DimensionMap` uses for speed, bypass this — hence the manual `'subGroups' => ...` keys there.

### The map frontend: three owners, one DOM

`resources/js/Components/Globe.jsx` is an orchestrator (~330 lines). The real work is split by *who owns what*:

- **React** owns the DOM outside `<svg>`, the props, and the tooltip's content.
- **`lib/globe/GlobeScene.js`** owns everything inside `<svg>` — layers, joins, culling, the render pass. It is constructed **once** and updated through `setData`. Do not reintroduce create-and-update-in-one-pass; that is what previously forced per-layer existence guards, a DOM probe for "is this the first run", and four props mirrored into refs.
- **`lib/globe/Camera.js`** owns rotation, zoom, drag, inertia and the focus animations. This state is deliberately *not* React state — it changes up to once per frame. One object owns all motion so `stop()` can genuinely stop it.

The scene reaches React handlers through `getHandlers()` at call time (a single `useLatestRef`), which is why listeners bound once on `enter` still see current props.

Layers are appended in fixed paint order and never reordered:
`circle.background · g.graticules · g.polities · g.current-polities · g.labels · defs · circle.shadow`

In the frontend, a **feature** is a GeoJSON feature (`useFeatures`, `featuresById`) and a **polity** is a map entry or the detail payload. A union has no feature; the globe frames it by its members' features (`focusTarget()`).

### Colouring is generated CSS, not D3 attribute writes

`Pages/ExploreMap.jsx` renders no map. It generates two stylesheets from the group colours (`lib/map/styles/`) and a set of SVG stripe `<pattern>` definitions for polities belonging to several groups at once.

Highlighting is then one class mutation: polity paths carry `g<id>`/`sg<id>` classes, and the scene sets `active-g<id>`/`active-sg<id>` on the `<svg>`. The browser recolours hundreds of paths in one style recalculation, with no React render and no D3 loop.

**React must never render a `className` onto that `<svg>`.** The scene owns the attribute outright, including `active-g-all` from the "show all groups" switch. They have to share one element because the generated stylesheet matches compound selectors such as `.active-g-all.active-sg139`.

### Geometry loading and culling

`lib/globe/resolutions.js` lists three geometries and the largest globe, as a radius in pixels, each still looks right on: `low`, `medium`, `high`. `hooks/useFeatures.js` fetches the one the resting globe needs; the scene picks one on every render and asks for a finer file (`onDetailNeeded`) when it has none that is good enough, so a phone rarely loads more than the low one. If a file is missing, the next finer one is used. The choice depends on the size of the globe, never on whether it is moving: switching at the end of a drag would cost one very slow frame each time.

`features` is whichever geometry arrived first and never changes; the elements, the lookups and the label order come from it. Only the shapes drawn come from `resolutions`.

Each feature gets a precomputed spherical cap (`lib/geo/featureBounds.js`). `lib/globe/culling.js` rejects most of the world with a dot product, and `lib/globe/featurePath.js` uses the same cap to skip d3's horizon clipping, its most expensive step, for everything not near the rim. Labels are laid out on every render, sized by an estimate of each polity's size on screen from a box measured once per geometry: measuring the projected outlines would cost about as much as drawing the globe. They are culled with an extra margin so they do not appear distorted on the rim.

`getBaseScale()` measures the **window**, not the map container, deliberately: the globe keeps its size when the container shrinks to 34vh for the detail panel.

## Things that will bite you

- **d3-geo polygon winding.** A ring wound the wrong way is still a valid polygon — it means the whole sphere *minus* that shape, and silently yields a centroid on the far side and a bounding box covering the viewport. Test fixtures must be wound correctly by hand.
- **`names` has no foreign key.** It is a morph, so deleting a polity, a geoscheme level or a node leaves its names behind. Delete them explicitly; the importers do it through `App\Console\Concerns\ResetsTables`.
- **`import:polities` invalidates everything after it.** It deletes and recreates every polity, so assignments, flags, shapes and borders go with them. Run `import:world`, which always runs the later steps too, rather than `import:polities` alone.
- **`nodes.kind` is a cache.** Never write it anywhere but `NodeGraph::rebuild()`, and call `rebuild()` after changing a dimension's nodes or edges — until then the closure and the kinds describe the old graph.
- **NULL in a unique index.** MySQL and MariaDB treat NULLs as distinct, so `polities.parent_key` and `names.languoid_key` are generated columns coalescing to 0. Unique lookups and `updateOrCreate` keys must use the real columns; the generated ones are read-only.
- **`updateOrCreate` keys are raw column names.** The first array goes into the `WHERE` as written, so camelCase keys fail in SQL even though the model is camelCased. Write through a relation (`$polity->shapes()->updateOrCreate(['kind' => …], …)`) or use snake_case keys.
- **The `names` collation ignores case, accents and trailing spaces.** Source files rely on it (`germany`, `He'Sapa`); `PolityDirectory` falls back to a collation query when an exact match fails.
- **`Artisan::call` reuses command instances** within one process, as `import:world` does. A command must reset its state in `handle()`.
- **`php artisan serve` drops environment variables set on the command line.** Herd's `php.ini` puts the environment into `$_ENV`, and `serve` passes only a short allowlist on to the PHP server it starts, so `DB_DATABASE=other php artisan serve` still serves the database named in `.env`. To override one, run PHP's server directly from `public/`: `php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`.
- **Vite HMR can serve a stale module** after an edit, and the browser console buffer survives reloads. When verifying a change in the browser, hard reload and confirm behaviour against the DOM rather than trusting the log.
