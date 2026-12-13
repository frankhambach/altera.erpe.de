# Altera

A database, factbook and interactive map for the world of
[Atlas Altera](https://www.atlasaltera.com). The live site is at
**[altera.erpe.de](https://altera.erpe.de)**.

## Background

Atlas Altera is a fictional, alternate-history political map of Earth. It
redraws the world's borders to make room for the peoples who lost out when the
real ones were drawn. Where our world has around two hundred countries, Altera
has well over a thousand. A country there generally stands for a real
ethno-linguistic group, and there are more than a thousand official languages
at state level. The project aims to give every language family at least one
language on the map, including families that are being revitalized.

The extra countries are what makes the atlas useful. On a real political map a
single state can hide dozens of languages and cultures. On Altera's map each
of them has a place, so the fictional world becomes a way to learn about the
real one.

## What this repository is

The application behind altera.erpe.de, which turns the atlas into structured,
explorable data:

- **Database.** Every polity on the map: independent states, unions and their
  members, dependencies and mandates. Each is placed in a geoscheme (landmass,
  continent, region, quarter, area) and linked to the languages, scripts and
  religions of a set of shared taxonomies. Every language and script points
  back to its real-world counterpart through Glottolog, ISO 639, Linguasphere,
  ISO 15924 and Wikidata identifiers.
- **Factbook.** A detail page for each polity, with its names, official names
  and demonyms, flag, capital, area, political status, languages and scripts.
- **Interactive map.** A globe at `/explore/globe` that shows about 1,570
  polities. You can colour it by federations, regions, languages or scripts,
  and select a polity to open its factbook entry.

The world data is not part of the repository. It comes from the atlas's
spreadsheets and GeoJSON files and is loaded with `php artisan import:world`.

## Stack

Laravel 13 on PHP 8.5, Inertia 3 with React 19, Vite, Tailwind 4, D3 for the
globe, and MariaDB 11.8.

## Development

```bash
composer install
npm install
php artisan migrate
php artisan import:world manifest.json   # see ImportWorld for the format

php artisan serve    # backend on :8000
npm run dev          # Vite dev server; both must run

composer test        # Pest (needs an altera_testing MariaDB database)
npm test             # Vitest
```

## Further reading

- [`DOMAIN.md`](DOMAIN.md): the domain model, including polity kinds,
  taxonomies, assignments and dimensions.
- [`DEPLOYMENT.md`](DEPLOYMENT.md): server and GitHub setup for deploying to
  altera.erpe.de.
- [`CLAUDE.md`](CLAUDE.md): architecture notes and the commands for importing
  world data.
