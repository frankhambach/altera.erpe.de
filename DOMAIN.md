# Altera — Domain Model

Altera is a fictional world that resembles our own, with far more countries in
it. The extra countries are the point: they give a map surface to cultures and
above all to **languages** that are invisible on a political map of the real
world, where a single state can swallow dozens of them. The atlas is a vehicle
for learning about our world by looking at a fictional one, and the data model
is built around that — every in-universe language and script carries a
**source** pointing back at its real-world referent.

Two models carry the weight: the **country** (who governs what) and the
**culture** (who lives there, and how they speak, write and believe). They meet
at the **state**: a state is both a country's government and a culture's
bearer.

This document describes the model as it exists in `app/Models`, `app/Enums`,
`app/Support` and `database/migrations`. Where the code and the intent diverge,
§9 says so.

---

## 1. Territories

A **territory** is anything with an extent on the globe. Territories are not a
table or a base class — they are a *role*, composed from four traits in
[`app/Support`](app/Support) and addressed polymorphically through the morph map
in [`AppServiceProvider`](app/Providers/AppServiceProvider.php:19).

| Territory | Morph alias | Name | Official name | Demonym | Flag | Geometry |
| --- | --- | :-: | :-: | :-: | :-: | :-: |
| [`Landmass`](app/Models/Landmass.php) | `landmass` | ✓ | | | | ✓ |
| [`Continent`](app/Models/Continent.php) | `continent` | ✓ | | | | ✓ |
| [`Region`](app/Models/Region.php) | `region` | ✓ | | | | ✓ |
| [`Quarter`](app/Models/Quarter.php) | `quarter` | ✓ | | | | ✓ |
| [`Area`](app/Models/Area.php) | `area` | ✓ | | | | ✓ |
| [`FederalState`](app/Models/FederalState.php) | `federal_state` | ✓ | ✓ | ✓ | ✓ | ✓ |
| [`FederatedState`](app/Models/FederatedState.php) | `federated_state` | ✓ | | | ✓ | ✓ |
| [`UnitaryState`](app/Models/UnitaryState.php) | `unitary_state` | ✓ | ✓ | ✓ | ✓ | ✓ |
| [`Dependency`](app/Models/Dependency.php) | `dependency` | ✓ | | ✓ | ✓ | ✓ |

[`Country`](app/Models/Country.php) is in the morph map but is **not** a
territory: it has no name, no geometry and no flag of its own. It borrows all
three from its state (§3).

### 1.1 Names

Names are separate rows rather than columns, because they are grammatical
objects rather than strings.

- [`TerritoryName`](app/Models/TerritoryName.php) — the everyday name, plus a
  [`GrammaticalNumber`](app/Enums/GrammaticalNumber.php) of `none`, `singular`
  or `plural`. The number drives article and verb agreement in prose ("Kyutsu
  is…", "the Kalmarian Isles are…"). Every territory has exactly one.
- [`TerritoryOfficialName`](app/Models/TerritoryOfficialName.php) — the long
  form: the *United States of America* to the name's *America*. Declared on
  `FederalState` and `UnitaryState`, and populated by
  `import:countries --officialNames=` for federal states only.
- [`TerritoryDemonym`](app/Models/TerritoryDemonym.php) — `prefix`, `noun` and
  `adjective` for the people of the territory. Declared on `FederalState`,
  `UnitaryState` and `Dependency`; **not** on `FederatedState`.

All three are `morphOne` and hang off the territory. Because a territory has no
name column, name-based lookup runs the other way round: the importers resolve a
spreadsheet string by querying `TerritoryName` and following `->territory` back
(see [`ImportGeometries`](app/Console/Commands/ImportGeometries.php:158)).

### 1.2 Geometry

[`TerritoryGeometry`](app/Models/TerritoryGeometry.php) is a `MultiPolygon` in
SRID 4326, tagged with a [`Resolution`](app/Enums/Resolution.php) of `low`,
`medium` or `high` and attached `morphMany`, so one territory holds one polygon
set per resolution.

Only the three **leaf** territories are given geometry by import: unitary
states, federated states and dependencies. Every other territory's geometry —
area, quarter, region, continent, landmass, and **federal state** — is
*inferred* by unioning its constituents; nothing stores it, and the GeoJSON fed
to `import:geometries` is not supposed to contain a federal state at all.
`HasGeometry` is nevertheless declared on the aggregates, so the relation exists
and reads empty.

`import:geometries` doubles as the build step for the client map: it rewinds
every ring to d3-geo's winding convention and writes
`storage/app/public/geojson/territories.d3.<resolution>.geojson`.

### 1.3 Flags and colours

[`TerritoryFlag`](app/Models/TerritoryFlag.php) records a
[`FlagShape`](app/Enums/FlagShape.php) — 28 of them, from `square` through
`swallowtail` to `wankel_shield` — and an `attribution` string. The artwork is
not in the database: `import:flags` cleans each SVG and writes it to
`storage/app/public/flags/<slug>.svg`. Only states and dependencies have flags.

[`TerritoryRepresentation`](app/Models/TerritoryRepresentation.php) holds an
editorial colour for a territory as a 3-byte integer. It is a morph, but only
`Region` declares the relation and only regions are populated
(`import:countries --representations=`). A group with no representation falls
back to a hash of its name in
[`MapController`](app/Http/Controllers/MapController.php).

---

## 2. The geoscheme

The **Society of Nations** — Altera's United Nations — maintains a geoscheme
that groups countries. It is a strict containment hierarchy with one deliberate
escape hatch.

```
Landmass
└── Continent
    └── Region
        └── Quarter            (optional)
            └── Area
                └── Country · Dependency
```

Each level `belongsTo` the one above and `hasMany` below. `Quarter` is the only
nullable link: `areas.quarter_id` may be null.

**Multi-regional areas.** Most areas sit inside a quarter and therefore inside a
single region. A few span regions — their countries do not all fall in the same
one. Such an area has **no quarter and no region of its own**; instead each of
its countries carries its own regional placement. This is why `countries` and
`dependencies` each store *both* `area_id` and `region_id` rather than deriving
the region through the area. The importer decides it automatically: a quarter is
created and attached only when every country of the area resolves to one region
([`ImportCountries`](app/Console/Commands/ImportCountries.php:108)).

Regions are the geoscheme's presentation unit — the groups of the `regions` map
aspect, with areas as their subgroups — and the only level carrying an editorial
colour.

---

## 3. Countries and states

A [`Country`](app/Models/Country.php) is a sovereign entry in the geoscheme. It
holds:

- a unique 3-letter `code` and a `slug`,
- a `capital` (null when the capital's name equals the country's),
- `area_id` and `region_id` — its geoscheme placement (§2),
- a polymorphic `state`, which is either a `UnitaryState` or a `FederalState`.

The state is where identity lives. `Country` is the geoscheme's handle on it;
the state is the thing with a name, a flag and a shape.

### 3.1 How states are classified

Altera classifies a state along two axes. The first is **self-rule**, of which
there are three degrees:

- **Sovereignty** — sovereign self-government.
- **Autonomy** — non-sovereign self-government.
- **Territory** — limited self-government.

The second is the **power arrangement** the state stands in. Each arrangement
implies exactly one degree of self-rule, and it is the arrangement — not the
degree — that the schema stores, spread across three enums and one model that
needs no enum at all:

| Power arrangement | Self-rule | Stored as |
| --- | --- | --- |
| Unitary sovereignty | Sovereignty | `UnitaryState` · `independency` |
| Federal sovereignty | Sovereignty | `FederalState` · `federation` |
| Confederate sovereignty | Sovereignty | `FederalState` · `confederation` |
| Confederated sovereignty | Sovereignty | `FederatedState` · `interdependency` |
| Federated autonomy | Autonomy | `FederatedState` · `codependency` |
| Capital territory | Territory | `FederatedState` · `archidistrict` |
| Dependent territory | Territory | `Dependency` (no enum) |
| Reserve territory | Territory | `UnitaryState` · `mandate` |

Two readings follow from the table and are worth keeping in mind, because the
enum names alone do not give them away:

- **A confederation's members stay sovereign; a federation's do not.** An
  `interdependency` is a sovereign state inside a `confederation`; a
  `codependency` is an autonomous, non-sovereign state inside a `federation`.
  The two names share their stems with the two federal-state types for exactly
  that reason. Nothing in the schema enforces the pairing, though — a
  `federation` holding `interdependency` members is representable, and no
  importer or validation rejects it.
- **The degree of self-rule is not stored anywhere.** It is a property of the
  arrangement, derivable from the table above but absent from the schema; there
  is no self-rule enum and no column for it.

### 3.2 Unitary states

A [`UnitaryState`](app/Models/UnitaryState.php) is governed as one piece. Its
[`UnitaryStateType`](app/Enums/UnitaryStateType.php) is:

- `independency` — unitary sovereignty, a fully sovereign state;
- `mandate` — a reserve territory, administered by the Society of Nations, with
  limited self-government.

Either way it has one geometry, one flag and one culture.

### 3.3 Federal states

A [`FederalState`](app/Models/FederalState.php) is governed as a union of
federated states. Its [`FederalStateType`](app/Enums/FederalStateType.php) is
`federation` or `confederation`.

The federal state is the entity that carries the official name, and the one
whose geometry is a composite of its parts. It also carries a culture of its own
(§4.1), which stands for the **lingua franca of the federation** rather than for
any one constituent's language.

A [`FederatedState`](app/Models/FederatedState.php) is a constituent. It has its
own `slug`, `capital`, flag, geometry and — crucially — **its own culture**. Its
2-letter `code` is unique only within its federal state; the full code is
written `FED-XY`. Its
[`FederatedStateType`](app/Enums/FederatedStateType.php) is:

- `codependency` — federated autonomy: a non-sovereign member of a federation;
- `interdependency` — confederated sovereignty: a sovereign member of a
  confederation;
- `archidistrict` — a capital territory, holding the federal capital, with
  limited self-government. When `import:languoids` derives a dialect's name from
  the territory that speaks it, an archidistrict is substituted by its federal
  state ([`ImportLanguoids`](app/Console/Commands/ImportLanguoids.php:260)), so
  the dialect is named after the federation rather than after the capital
  district.

Federated states are the real drawing units inside a federation: colouring by
language splits a federation into its parts, which is precisely the visibility
the project exists for.

### 3.4 Dependencies

A [`Dependency`](app/Models/Dependency.php) `belongsTo` a `Country` but sits in
the geoscheme independently — it carries its own `area_id` and `region_id` and
**need not share either with the country it depends on**. An island held by a
country on the far side of the world is the normal case, not an exception.

It has a `slug`, a 2-letter `code` (written `ABC-XY` with the parent country's
code), a `capital`, a name, a demonym, a flag, a geometry and a culture.

### 3.5 What actually gets drawn

The globe draws one path per culture-bearing leaf territory: **unitary states,
federated states and dependencies**. A federal state appears on the map only
through its federated states.

---

## 4. Culture

A [`Culture`](app/Models/Culture.php) is the human side of a territory — what is
spoken, written and believed there, plus how much land and how many people. It
`morphTo` a `state`, and a state `morphOne`s it back.

| Field | Meaning |
| --- | --- |
| `slug` | unique; **always equal to the slug of its territory**, and the URL key for `/explore/country/{slug}` |
| `area` | the territory's area in square kilometres; unsigned integer, nullable |
| `population` | unsigned integer, nullable |
| `languoid_id` | §5 — nullable, `set null` |
| `script_id` | §6 — nullable, `set null` |
| `sect_id` | §7 — nullable, `set null` |
| `epidoxy_id` | §7 — nullable, `set null` |

That the culture's slug equals its territory's is an **invariant**, not a
coincidence of how the importer happens to build the two. It is what lets a URL
name a culture and a route resolve a territory.

Culture is the deliberate extension point: languoid, script, sect and epidoxy
are four relations on one model precisely so that a fifth can be added without
touching anything structural. Epidoxy, the most recent of them, was added
exactly that way.

Culture is also what the map is keyed by. Every entry in the `cultures` array
that `MapController::getMap()` sends to the browser is a culture id, and every
SVG path on the globe is one culture.

### 4.1 Who bears a culture

All four state-like territories do — unitary states, federated states,
dependencies **and** federal states — but they do not all mean the same thing by
it.

For the three leaf territories the culture is the culture *of that place*: what
is spoken, written and believed inside those borders. For a federal state the
culture is a **lingua franca**: the language that serves the federation across
its constituents, which may be none of the constituents' own. This was a
relatively recent addition to the model, and it is the reason a federal state
has a culture at all despite never being drawn.

Because a federation's lingua franca is not the culture of any particular patch
of ground, it is deliberately **not** on the map: `getMap()` reads only cultures
whose `state_type` is `unitary_state`, `federated_state` or `dependency`. A
federal state's culture is a fact about the federation — a languoid, a script, a
sect and an epidoxy, carried alongside the federation's aggregate area and
population — and `import:countries`, `import:languoids`, `import:scripts` and
`import:religions` all populate it on the same footing as any other. It simply
has no colour on the globe, and as of today no route that reads it either (§9).

---

## 5. Languoids

[`Languoid`](app/Models/Languoid.php) is adapted from
[Glottolog](https://glottolog.org/)'s term of art: one model for a node at any
level of the language tree, rather than separate models for languages, dialects
and families.

Every languoid has a `name` — the name of the thing **in the Altera universe** —
a `slug`, and a [`LanguoidType`](app/Enums/LanguoidType.php):

`family` · `branch` · `genus` · `creole` · `lect` · `dialect`

### 5.1 The tree

Ancestry is a **many-to-many** self-relation through `languoids_languoids`
(`parent_languoid_id` → `child_languoid_id`), exposed as `parents()` and
`children()`. It is many-to-many rather than a parent column because **creoles
have several parents** — that is the whole reason for the pivot table.

A languoid with no parents is a **family**, and families are the top-level
groups of the `languages` map aspect.

`family_languoid_id` and `genus_languoid_id` on the `languoids` table are a
**derived cache, not the source of truth**.
`populateFamilyAndGenusRelationships()` in
[`ImportLanguoids`](app/Console/Commands/ImportLanguoids.php:485) walks
`parents()` upward: the root ancestor becomes the family, the node one level
below it the genus. Where the walk is ambiguous — a creole, or any multiple
parentage — both are set to null, and the consumer falls back to the recursive
CTE in
[`MapController::getCountry()`](app/Http/Controllers/MapController.php:145).
Anything that must be correct for creoles has to use `parents()`.

### 5.2 Sources and representation

[`LanguoidSource`](app/Models/LanguoidSource.php) is the bridge back to our
world. It names the real language the Alteran one stands for and records
`glottologCode`, `isoCode` (ISO 639-3), `linguasphereCode`, `wikidataId`, free
`notes`, and a [`LanguoidStatus`](app/Enums/LanguoidStatus.php):

`unknown` · `safe` · `vulnerable` · `endangered` · `resurging` · `revivable` · `extinct`

The status is the pedagogical payload — the reason a reader looking at an
invented map learns which real language is dying.

[`LanguoidRepresentation`](app/Models/LanguoidRepresentation.php) carries the
editorial `color` (3-byte integer) and a prose `narrative`. In practice it is
set on families, which is where the map reads it.

---

## 6. Scripts

A [`Script`](app/Models/Script.php) is a writing system, with an in-universe
`name`, a `slug` and a 3-letter `code`. Its typology is seven enums:

| Attribute | Enum | Values |
| --- | --- | --- |
| `type` | [`ScriptType`](app/Enums/ScriptType.php) | `abjad`, `abugida`, `alphabet`, `charactery`, `featurary`, `ideatary`, `syllabary`, `none` |
| `case` | [`ScriptCase`](app/Enums/ScriptCase.php) | `bicameral`, `ideocameral`, `unicameral`, `none` |
| `fitting` | [`ScriptFitting`](app/Enums/ScriptFitting.php) | `continual`, `interpunctual`, `interspatial`, `none` |
| `flow` | [`ScriptFlow`](app/Enums/ScriptFlow.php) | `linear`, `zig_zag`, `none` |
| `format` | [`ScriptFormat`](app/Enums/ScriptFormat.php) | `columns`, `rows`, `none` |
| `horizontalOrientation` | [`ScriptHorizontalOrientation`](app/Enums/ScriptHorizontalOrientation.php) | `left_to_right`, `right_to_left`, `none` |
| `verticalOrientation` | [`ScriptVerticalOrientation`](app/Enums/ScriptVerticalOrientation.php) | `downwards`, `upwards`, `none` |

[`ScriptSource`](app/Models/ScriptSource.php) is the real-world bridge,
mirroring `LanguoidSource`: `name`, `notes`, `isoCode` (ISO 15924),
`omniglotCode`, `wikidataId`.

Scripts are flat — the `scripts` aspect has groups but no subgroups.

---

## 7. Religion

Religion is the one cultural axis a culture holds **twice over**, because a
population can practise two faiths at once.

- [`Religion`](app/Models/Religion.php) — `name`, `slug`. The top-level faith.
- [`Sect`](app/Models/Sect.php) — `name`, `slug`, `belongsTo` a religion. A
  variant or denomination. **A culture points at a sect, never at a religion
  directly**; the religion is reached through the sect. In the `religions`
  aspect, religions are the groups and sects the subgroups.
- [`Epidoxy`](app/Models/Epidoxy.php) — `name`, `slug`; a separate faith,
  religion or sect that **co-exists with the main religion** rather than
  replacing it. The model is for syncretism; the easiest real-world analogy is
  the East, where Buddhism settled onto and grafted itself into indigenous
  belief systems, leaving both live at once. A culture's `sect_id` names what it
  mainly professes; its `epidoxy_id` names what it also practises alongside.

The two are deliberately **not** the same shape. The main religion is modelled
in two tiers (religion → sect) so the map can group sects under their faith; the
epidoxy is a single flat name, independent of the religion/sect tree, imported
from its own spreadsheet column and rendered as a plain line in the tooltip. A
religion and an epidoxy with the same name are two unrelated rows in two
unrelated tables.

Unlike the other cultural axes, none of the three carries a **source model** —
nothing maps an Alteran faith back to a real-world one the way `LanguoidSource`
and `ScriptSource` do.

`religions` is implemented end to end in `MapController`, `aspects.js`,
`Tooltip.jsx` and the route whitelists, but is marked `available: false` in
[`aspects.js`](resources/js/lib/map/aspects.js) and so is absent from the
switcher.

---

## 8. Conventions

**camelCase attributes, snake_case columns.** Models extend
[`App\Models\Model`](app/Models/Model.php), which uses Eloquence's
`CamelCasing`: `stateType`, `federalStateId`, `grammaticalNumber` in PHP and in
JSON; `state_type`, `federal_state_id`, `grammatical_number` in MySQL. Raw
`DB::table()` queries bypass this entirely, which is why `getMap()` spells its
output keys by hand. Five models — `Religion`, `Sect`, `Epidoxy`,
`TerritoryFlag`, `TerritoryGeometry` — extend Laravel's base `Model` instead,
and are snake_case throughout.

**Slugs are the public identifier.** Every substantive table has a unique
`slug`; ids never appear in URLs. `/explore/country/{countrySlug}` resolves
against `cultures.slug`, not against a state or a country.

**Codes are in-universe and validated.** Country codes are 3 letters, federated
state and dependency codes 2. `import:countries` warns when a code uses a letter
that does not appear in the territory's name.

**Colours are 3-byte integers.** `territory_representations.color` and
`languoid_representations.color` are stored numeric and rendered with
`dechex()`, zero-padded to six digits.

**Deletion is restrictive.** Geoscheme links are `onDelete('restrict')`;
subordinate rows (federated states, sources, representations) cascade; cultural
references from `cultures` are `set null`.

**Lazy loading is off.** `Model::preventLazyLoading(true)` is global, so every
relation a request touches must be eager-loaded — hence the `$with` arrays on
`Area`, `Continent`, `Country`, `Dependency`, `Landmass`, `Languoid`, `Quarter`
and `Script`, and the `morphWith()` map in `getCountry()`.

---

## 9. What the model cannot yet express

Three gaps in the model itself, recorded so they stay deliberate rather than
being rediscovered as bugs. Each is a thing the domain plainly has and the
schema has no room for.

1. **A federated state's people cannot be named.** `HasDemonym` is declared on
   `FederalState`, `UnitaryState` and `Dependency` only, so there is no demonym
   for a codependency, an interdependency or an archidistrict — the territories
   whose language the `languages` aspect exists to show. `import:languoids`
   feels this: when it derives a dialect name from the territory that speaks it,
   it can reach for `$territory->demonym->adjective` for a unitary state but
   must fall back to the bare name for a federated state.

2. **A unitary state's official name has nowhere to come from.**
   `HasOfficialName` is declared on `UnitaryState`, but
   `ImportCountries::readOfficialNames()` filters on
   `territory_type = 'federal_state'`, so the relation is always empty. Whether
   a unitary state should have a long form at all is a modelling question, not
   an import bug.

3. **A faith has no real-world source.** `Languoid` and `Script` each have a
   `*Source` carrying codes, a Wikidata id and — for languages — an
   endangerment status, which is what lets the atlas teach. `Religion`, `Sect`
   and `Epidoxy` have none, so nothing connects an Alteran faith to the one it
   stands for. This is the largest asymmetry between the three cultural axes.

Code-level traps — a relation declared on the wrong side, a `match` missing an
arm, an importer filter wider than the rule it enforces — live under **Things
that will bite you** in [`CLAUDE.md`](CLAUDE.md) instead, since they are things
to avoid while editing rather than facts about Altera.
