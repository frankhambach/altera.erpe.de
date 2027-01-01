# Altera — Domain Model

Altera is a fictional world that resembles our own, with far more countries in
it. The extra countries are the point: they give a map surface to cultures and
above all to **languages** that are invisible on a political map of the real
world, where a single state can swallow dozens of them. The atlas is a vehicle
for learning about our world by looking at a fictional one, and the data model
is built around that — every in-universe language and script carries a
**source** pointing back at its real-world referent.

Four ideas carry the model:

- **Polities** — every arrangement of power on the map, in one table, with a
  parent link for members and dependencies (§1).
- **Taxonomies** — languages, scripts, religions and epidoxies, each a graph of
  **nodes** of one shared shape (§4).
- **Assignments** — a polity is given a node of a taxonomy in a role: the
  language spoken there, the script written, the sect followed (§5).
- **Dimensions** — every way a polity can be classified, and so every way the
  globe can be coloured (§7).

Names, with their grammatical number, are one table for everything nameable
(§3).

This document describes the model as it exists in `app/Models`, `app/Enums`,
`app/Support` and `database/migrations`. §9 records what it cannot yet express.

---

## 1. Polities

A [`Polity`](app/Models/Polity.php) is a country, a member of a union, a
dependency or a mandate — anything that governs a patch of the map. It holds:

- a unique `slug`, the URL key of `/explore/country/{slug}`;
- a [`PolityKind`](app/Enums/PolityKind.php) (§1.1);
- a `parent_id`, for members and dependencies (§1.2);
- a `code`: three letters at the top level, two under a parent, unique among
  its siblings; `fullCode()` writes it `ABC-XY`;
- a `capital`, stored even where it equals the polity's name;
- an `area_id` and `region_id`, its own geoscheme placement (§2);
- `area_km2` and `population`. The area is calculated from the map by
  `import:topology`, and a union's is the sum of its members'. The spreadsheet's
  value stays only where a polity has no land on the map.

Its names, flag, shapes and borders hang off it (§3, §6). There is no separate
country or culture: what a place speaks, writes and believes is a set of
assignments on the polity itself (§5).

### 1.1 Kinds and self-rule

Altera classifies a polity along two axes. The first is **self-rule**, of which
there are three degrees ([`SelfRule`](app/Enums/SelfRule.php)):

- **Sovereignty** — sovereign self-government.
- **Autonomy** — non-sovereign self-government.
- **Territory** — limited self-government.

The second is the **power arrangement** the polity stands in, which is what
`kind` stores. Each arrangement implies exactly one degree of self-rule, so the
degree is derived (`$kind->selfRule()`) and never stored.

| Kind | Power arrangement | Self-rule | Parent |
| --- | --- | --- | --- |
| `independency` | Unitary sovereignty: a fully sovereign state governed as one piece | Sovereignty | — |
| `federation` | Federal sovereignty: a union of codependencies | Sovereignty | — |
| `confederation` | Confederate sovereignty: a union of interdependencies | Sovereignty | — |
| `interdependency` | Confederated sovereignty: a sovereign member of a confederation | Sovereignty | confederation |
| `codependency` | Federated autonomy: a non-sovereign member of a federation | Autonomy | federation |
| `archidistrict` | Capital territory: the member holding a union's capital | Territory | federation or confederation |
| `dependency` | Dependent territory: belongs to another polity but lies apart from it | Territory | independency, federation or confederation |
| `mandate` | Reserve territory, administered by the Society of Nations | Territory | — |

**A confederation's members stay sovereign; a federation's do not.** The names
share their stems for that reason, and the pairing is enforced: a codependency
cannot sit in a confederation, nor an interdependency in a federation.

`PolityKind` groups the kinds as the rest of the code needs them:

- `isFederal()` — federation and confederation, the **unions**;
- `isMember()` — codependency, interdependency and archidistrict;
- `isAtomic()` — everything but a union. An atomic polity is a cell of the land
  partition: its land is not the union of other polities' land. Only atomic
  polities have shapes, and only they are drawn on the globe. A dependency
  does not make its parent non-atomic, because it holds land outside the
  parent's.
- `inheritsPlacement()` — the members (§1.2).

### 1.2 Parents, members and dependencies

`parent()` and `children()` link a polity to the one it belongs to. The tree is
at most one level deep: a dependency of a member, for instance, is refused.

**A member takes its placement from its union.** It has no `area_id` or
`region_id` of its own; `effectiveArea()` and `effectiveRegion()` read the
parent's. Members are the real drawing units inside a union: colouring by
language splits a federation into its parts, which is precisely the visibility
the project exists for.

**A dependency places itself.** It carries its own area and region and **need
not share either with the polity it depends on**. An island held by a country
on the far side of the world is the normal case, not an exception.

**A union is never drawn.** Its land is its members' land. It still has names,
a flag, a capital, an area and a population, and it holds assignments: its
language is a **lingua franca** — the language that serves the union across its
members, which may be none of their own — while its script and faith are
ordinary primary assignments. Its almanach page describes it as a federation
or confederation of its members, and the globe frames it by their outlines.

### 1.3 Where the rules are enforced

Every rule above is enforced twice where the database can express it.

- **The database** checks the row-local rules with `CHECK` constraints on
  `polities` (a placement is complete or absent, members inherit theirs,
  dependencies and top-level polities have their own), and unique codes per
  parent through the generated column `parent_key` (§8).
- **The model** checks those and the rules that span rows — whether a parent's
  kind may hold a child of this kind — in a `saving` hook, and throws
  [`DomainRuleViolation`](app/Exceptions/DomainRuleViolation.php).

[`tests/Unit/Domain/DomainRulesTest.php`](tests/Unit/Domain/DomainRulesTest.php)
tries every refusal, including raw inserts that bypass the model.

---

## 2. The geoscheme

The **Society of Nations** — Altera's United Nations — maintains a geoscheme
that groups polities. It is a strict containment hierarchy with one deliberate
escape hatch.

```
Landmass
└── Continent
    └── Region
        └── Quarter            (optional)
            └── Area
                └── Polity     (every kind but the members)
```

Each level `belongsTo` the one above and `hasMany` below. `Quarter` is the only
nullable link: `areas.quarter_id` may be null.

**Multi-regional areas.** Most areas sit inside a quarter and therefore inside a
single region. A few span regions — their polities do not all fall in the same
one. Such an area has **no quarter and no region of its own**; instead each of
its polities carries its own regional placement. This is why `polities` stores
*both* `area_id` and `region_id` rather than deriving the region through the
area. `import:polities` decides it: a quarter is created and attached only when
every polity of the area lies in one region, and it warns where a quartered
area's region disagrees with a polity's.

Regions are the geoscheme's presentation unit — the groups of the `regions`
dimension, with areas as their subgroups — and the only level carrying an
editorial colour, `regions.color`.

The geoscheme levels have names (§3) but no geometry: an aggregate's land is
the union of its polities', computed and never stored.

---

## 3. Names

Names are rows rather than columns, because they are grammatical objects
rather than strings, and because anything may be named in more than one
language. One table, [`names`](app/Models/Name.php), serves every nameable
entity through the morph `named`: polities, the five geoscheme levels and
taxonomy nodes. The [`HasNames`](app/Support/HasNames.php) trait reads them.

A name has a [`NameKind`](app/Enums/NameKind.php):

| Kind | Meaning |
| --- | --- |
| `short` | The everyday name: *America*. Every entity has one. |
| `official` | The long form: *the United States of America*. Any polity may have one. |
| `demonym_noun` | A person from there: *an American*. |
| `demonym_adjective` | *American*, as in *American English*. |
| `demonym_prefix` | The combining form, as in compounds: *Belgo-* in *Belgo-Kalmarian*. |

Every name carries a [`GrammaticalNumber`](app/Enums/GrammaticalNumber.php) of
`none`, `singular` or `plural`, which drives article and verb agreement in
prose ("Kyutsu is…", "the Kalmarian Isles are…"). It may also carry a
`romanization` and an `ipa` transcription.

`languoid_id` says which language a name is given in. Null is the **default
English name**, which is what the site shows; a name in an in-universe language
points at a language node (§4), and nothing else. There is exactly one name per
entity, kind and language. `nameOf()`, `nameText()` and `demonym()` read the
loaded `names` relation and never query.

**Every polity can have a demonym and an official name.** A member's demonym is
stored only where it differs from its union's: the source sheet repeats the
union's for most members.

Because no entity has a name column, name-based lookup runs the other way
round: the importers resolve a spreadsheet string by searching `names`, through
[`PolityDirectory`](app/Support/Import/PolityDirectory.php), which falls back to
the column's collation so that `germany` and `He'Sapa` still find their polity.

---

## 4. Taxonomies

Languages, scripts, religions and epidoxies are four **dimensions** of one
shape: a graph of [`Node`](app/Models/Node.php)s in one table, joined by
`node_edges` (parent → child). Each dimension has a subclass that scopes
queries to it — [`Languoid`](app/Models/Languoid.php),
[`Script`](app/Models/Script.php), [`Faith`](app/Models/Faith.php) and
[`Epidoxy`](app/Models/Epidoxy.php) — and a row read through `Node` is hydrated
into its dimension's subclass. Edges never cross dimensions.

A node has a `slug`, unique within its dimension, names (§3), and two
classifications:

- **`level`**, a [`NodeLevel`](app/Enums/NodeLevel.php), is stored and
  editorial: what the source says the node is. Each dimension allows its own
  levels — languages `group` and `language`, scripts `script`, religions
  `religion` and `sect`, epidoxies `epidoxy`.
- **`kind`**, a [`NodeKind`](app/Enums/NodeKind.php), is **derived** from the
  level and the edges, and cached on the row. Only languages distinguish kinds
  beyond their level:

  | Kind | Level | Edges |
  | --- | --- | --- |
  | `family` | group | no parent |
  | `genus` | group | its parent is a family |
  | `branch` | group | any other group |
  | `lect` | language | one parent, a group — or none, an isolate |
  | `dialect` | language | one parent, a language |
  | `creole` | language | several parents |

### 4.1 The graph and its closure

`node_edges` is the source of truth. Everything that follows from it is
derived by [`NodeGraph::rebuild()`](app/Support/Graph/NodeGraph.php): the
closure table `node_ancestors` (every ancestor of every node, itself included
at depth 0) and the cached `kind`. The rebuild refuses cycles and
cross-dimension edges, and runs in one transaction; the importers call it
after changing a dimension's graph.

The closure answers the tree questions in one query each: a languoid's
`families()` and `genera()`, a node's `subGroups()` (its ancestors directly
below a root, which the map colours by), and `Languoid::outsideCreoles()`.

**Creoles are why the graph is a graph.** A creole has several parents, so it
descends from several families and the closure connects it to each of them.
Anything that must be right for creoles reads the closure or `parents()`,
never a single parent.

### 4.2 Styles and sources

[`NodeStyle`](app/Models/NodeStyle.php) carries a node's editorial `color` (six
hex digits) and, for language families, a prose `narrative` of where the
family is spoken, with links written `[name](country:slug)` or
`[name](continent:slug)`. A node without a
colour is coloured from a hash of its name.

[`Source`](app/Models/Source.php) is the bridge back to our world, available to
every dimension: the `name` of the real-world referent, free `notes` and a
`wikidataId`. Two dimensions extend it:

- [`LanguoidSource`](app/Models/LanguoidSource.php) — `glottologCode`,
  `isoCode` (ISO 639-3), `linguasphereCode`, and a
  [`LanguoidStatus`](app/Enums/LanguoidStatus.php):
  `unknown` · `safe` · `vulnerable` · `endangered` · `resurging` · `revivable` · `extinct`.
  The status is the pedagogical payload — the reason a reader looking at an
  invented map learns which real language is dying.
- [`ScriptSource`](app/Models/ScriptSource.php) — `isoCode` (ISO 15924) and
  `omniglotCode`.

### 4.3 Languages

`Languoid` is adapted from [Glottolog](https://glottolog.org/)'s term of art:
one model for a node at any level of the language tree. Groups are families,
genera and branches; languages are lects, dialects and creoles.

`import:languoids` names dialects after the polity that speaks them, from its
demonym adjective ("Achalense Spanish"); an archidistrict is replaced by its
union, so the dialect is named after the federation rather than after the
capital district. A row in the language sheet without a Glottolog code names no
language, and assigns none: five mandates — Dja, Jagana, Kalahari, Andamana and
Xingu — deliberately have no language, being largely untouched lands where
indigenous lects of several families are spoken and none is primary.

### 4.4 Scripts

Scripts are flat: every script is a root, and the `scripts` dimension has
groups but no subgroups. [`ScriptTypology`](app/Models/ScriptTypology.php)
holds the in-universe `code` and seven enums:

| Attribute | Enum | Values |
| --- | --- | --- |
| `type` | [`ScriptType`](app/Enums/ScriptType.php) | `abjad`, `abugida`, `alphabet`, `charactery`, `featurary`, `ideatary`, `syllabary`, `none` |
| `case` | [`ScriptCase`](app/Enums/ScriptCase.php) | `bicameral`, `ideocameral`, `unicameral`, `none` |
| `fitting` | [`ScriptFitting`](app/Enums/ScriptFitting.php) | `continual`, `interpunctual`, `interspatial`, `none` |
| `flow` | [`ScriptFlow`](app/Enums/ScriptFlow.php) | `linear`, `zig_zag`, `none` |
| `format` | [`ScriptFormat`](app/Enums/ScriptFormat.php) | `columns`, `rows`, `none` |
| `horizontalOrientation` | [`ScriptHorizontalOrientation`](app/Enums/ScriptHorizontalOrientation.php) | `left_to_right`, `right_to_left`, `none` |
| `verticalOrientation` | [`ScriptVerticalOrientation`](app/Enums/ScriptVerticalOrientation.php) | `downwards`, `upwards`, `none` |

### 4.5 Religions and epidoxies

A polity can practise two faiths at once, so faith is two dimensions.

- **Religions** are two-tiered: a `religion` with its `sect`s below it. **A
  polity is assigned a sect, never a religion**; the religion is reached
  through the sect's parent. On the map, religions are the groups and sects the
  subgroups.
- **Epidoxies** are a separate, flat dimension: a faith, religion or sect that
  **co-exists with the main religion** rather than replacing it. The model is
  for syncretism; the easiest real-world analogy is the East, where Buddhism
  settled onto and grafted itself into indigenous belief systems, leaving both
  live at once. An epidoxy shares no names with the religions and has no edges
  into their graph: a religion and an epidoxy of the same name are two
  unrelated nodes.

---

## 5. Assignments

An [`Assignment`](app/Models/Assignment.php) gives a polity a node of one
taxonomy dimension, in an [`AssignmentRole`](app/Enums/AssignmentRole.php):

- `primary` — the polity's own value: the language spoken there, the script
  written, the sect followed, the epidoxy practised alongside;
- `lingua_franca` — a union's language between its members (§1.2). A union is
  not drawn, so its language never colours the map; its members' own languages
  do.

A `rank` orders several values of one role; today every assignment has rank 1,
and the unique index on (polity, dimension, role, rank) keeps one primary
language per place.

Two rules keep assignments meaningful:

- **The node belongs to the dimension.** A composite foreign key
  `(node_id, dimension) → nodes(id, dimension)` lets the database refuse a
  script assigned as a language.
- **The node is of a level a polity can hold**
  (`Dimension::assignableLevels()`): a language, not a language group; a sect,
  not a religion. The model checks this, since it depends on the node's level.

`$polity->assignment(Dimension::Scripts)` reads a polity's value from its
loaded assignments.

---

## 6. Flags and geometry

[`Flag`](app/Models/Flag.php) records a [`FlagShape`](app/Enums/FlagShape.php) —
28 of them, from `square` through `swallowtail` to `wankel_shield` — and an
`attribution`. The artwork is not in the database: `import:flags` cleans each
SVG and writes it to `storage/app/public/flags/<slug>.svg`.

The map is a topology: each stretch of border or shore is one row in `arcs`, and
an outline is a list of arcs. The arcs exist in every
[`Resolution`](app/Enums/Resolution.php) (`low`, `medium`, `high`, `full`) with
the same end points, so an outline is stored once and drawn in any of them.

[`Shape`](app/Models/Shape.php) is the outline of one thing, and its
[`ShapeKind`](app/Enums/ShapeKind.php) says which: a polity's `land`, its waters
at `sea` or on `lakes`, or a `zone`, which belongs to a node instead of a polity.
Besides its polygons it has an area, a centre and a bounding box, whose west lies
east of its east where the shape crosses 180° longitude. A shape without polygons
is a point. Only atomic polities have shapes (§1.1).

`import:topology` fills both from the source map, whose layers name the polities.
A shape naming a union is refused, and a union's outline in the source is only
compared with its members'. The source keeps all waters in one layer; those that
connect to the open ocean are `sea`, the others `lakes`, so a polity without a
`sea` shape is landlocked.

[`Border`](app/Models/Border.php) says who borders whom, and its
[`BorderKind`](app/Enums/BorderKind.php) where: on `land`, at `sea` or on a
`lake`. Two polities are neighbours where their shapes share an arc, or where they
meet at 180° longitude: the source map cuts every shape there, so what meets on
that line has no arc in common. Each border has two rows, one from each side, with its length and its bearing: the direction
from the centre of that polity's land to the middle of the border, in degrees
clockwise from north. The bearing means little where a neighbour surrounds the
polity. `import:topology` derives the borders from the full resolution; like
shapes, they exist for atomic polities only.

---

## 7. Dimensions and the map

A [`Dimension`](app/Enums/Dimension.php) is a way of classifying polities, and
so a way of colouring the globe:

| Dimension | Source | Groups | Subgroups |
| --- | --- | --- | --- |
| `federations` (the default view) | polity structure | unions | — |
| `regions` | the geoscheme | regions | areas |
| `languages` | taxonomy | language families (roots) | their children |
| `scripts` | taxonomy | scripts | — |
| `religions` | taxonomy | religions | sects |
| `epidoxies` | taxonomy | epidoxies | — |

`isTaxonomy()` tells the two sources apart: only a taxonomy dimension has
nodes and assignments. The value doubles as the URL segment of
`/explore/globe/with/{dimension}`, and the routes take their whitelist from
`Dimension::urlSegments()`.

[`DimensionMap`](app/Map/DimensionMap.php) reshapes every dimension into the
same vocabulary — groups with subgroups, and the drawn polities with the
groups and subgroups they belong to — so nothing downstream learns what a group
is. A taxonomy polity belongs to the subgroups its node descends from; a polity
whose node is itself a root, as an isolate's language or any script is,
belongs to that group directly.

[`PolityDetail`](app/Map/PolityDetail.php) gives the almanach one payload for
every kind of polity.

---

## 8. Conventions

**camelCase attributes, snake_case columns.** Models extend
[`App\Models\Model`](app/Models/Model.php), which uses Eloquence's
`HasCamelCasing`: `parentId`, `areaKm2`, `grammaticalNumber` in PHP and in JSON;
`parent_id`, `area_km2`, `grammatical_number` in MySQL. Raw `DB::table()`
queries bypass this entirely, which is why `DimensionMap` spells its output
keys by hand.

**Slugs are the public identifier.** Every substantive table has a unique
`slug` (nodes: unique per dimension); ids never appear in URLs.
`/explore/country/{slug}` serves every kind of polity — the path predates the
polity model and stays as it is.

**Codes are in-universe and validated.** `import:polities` warns when a code
uses a letter that does not appear in the polity's name.

**Colours are six hex digits**, stored as `char(6)` on `regions` and
`node_styles`.

**Enums are strings.** `kind`, `level`, `role`, `dimension` and `status` are
`varchar` columns cast to backed enums, so adding a value is a code change, not
a migration.

**Generated keys stand in for NULL.** MySQL and MariaDB treat NULLs as
distinct in a unique index, so `polities.parent_key` and `names.languoid_key`
coalesce their nullable column to 0, and the unique indexes use them.

**Deletion.** Geoscheme links and polity parents are `restrict`; flags,
shapes, borders and assignments cascade from their polity, and edges, closure rows,
styles, sources and zone shapes from their node. `names` is a morph and has no
foreign key to what it names: whoever deletes an entity deletes its names
([`ResetsTables`](app/Console/Concerns/ResetsTables.php) does it for the
importers).

**Lazy loading is off.** `Model::preventLazyLoading(true)` is global, so every
relation a request touches must be eager-loaded, and the readers on
`HasNames` and `Polity` work on loaded relations only.

---

## 9. What the model cannot yet express

Recorded so they stay deliberate rather than being rediscovered as bugs.

1. **No faith has a source yet.** The schema gives religions, sects and
   epidoxies a `Source` like any node, but no spreadsheet supplies one, so
   nothing connects an Alteran faith to the one it stands for.
2. **No in-universe names yet.** `names.languoid_id`, `romanization` and `ipa`
   exist, but every imported name is a default English name without them.
3. **No organisations.** The Society of Nations, which administers the
   mandates, and alliances between polities have no table. A mandate's
   administration is implied by its kind, not recorded.
4. **One name per kind and language.** There is no room for alternative or
   historical names.
5. **Religions and epidoxies are not on the switcher.** Both work end to end
   and are reachable by URL, but
   [`dimensions.js`](resources/js/lib/map/dimensions.js) marks `religions`
   `available: false` and does not list `epidoxies`, and the tooltip has no
   block for epidoxies.

Code-level traps live under **Things that will bite you** in
[`CLAUDE.md`](CLAUDE.md) instead, since they are things to avoid while editing
rather than facts about Altera.
