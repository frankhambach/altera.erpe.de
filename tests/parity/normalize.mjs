#!/usr/bin/env node
/**
 * Rewrites a `snapshot:map` directory into a form two builds can be diffed in.
 *
 * Database ids differ between builds; slugs and names do not. So every id is
 * replaced by the slug of what it points at, or by the name where there is no
 * slug (the areas in the regions map). Arrays whose order carries no meaning
 * are sorted, row timestamps and internal foreign keys are dropped, and the
 * GeoJSON is reduced to one line per feature so a diff stays readable.
 *
 *   node tests/parity/normalize.mjs <snapshot dir> <output dir> [--rename from=to ...]
 *
 * `--rename` renames object keys before anything else, so a build that renamed
 * a payload key can be compared with one that did not.
 */
import fs from 'node:fs';
import path from 'node:path';

const args = process.argv.slice(2);
const renames = new Map();
const positional = [];
for (let i = 0; i < args.length; i++) {
    if (args[i] === '--rename') {
        const [from, to] = args[++i].split('=');
        renames.set(from, to);
    } else {
        positional.push(args[i]);
    }
}
const [inDir, outDir] = positional;
if (!inDir || !outDir) {
    console.error('usage: normalize.mjs <snapshot dir> <output dir> [--rename from=to ...]');
    process.exit(1);
}
fs.mkdirSync(outDir, {recursive: true});

const read = file => renameKeys(JSON.parse(fs.readFileSync(path.join(inDir, file), 'utf8')));
const write = (file, data) => fs.writeFileSync(path.join(outDir, file), JSON.stringify(data, null, 2) + '\n');
const files = fs.readdirSync(inDir);

function renameKeys(value) {
    if (Array.isArray(value)) return value.map(renameKeys);
    if (value === null || typeof value !== 'object') return value;
    return Object.fromEntries(Object.entries(value).map(([key, v]) => [renames.get(key) ?? key, renameKeys(v)]));
}

/** What identifies an entity across builds. */
const identity = entity => entity.slug ?? entity.name;

const byKey = key => (a, b) => String(key(a)).localeCompare(String(key(b)));

/** Keys that are row bookkeeping rather than content. */
const isBookkeeping = key => key === 'createdAt' || key === 'updatedAt' || (/^[a-z]+Id$/.test(key) && key !== 'wikidataId');

/**
 * Replaces `id` by the object's identity throughout, and drops bookkeeping
 * keys. Used for detail pages, where every object that has an id also carries
 * its slug or name.
 */
function stripIds(value) {
    if (Array.isArray(value)) return value.map(stripIds);
    if (value === null || typeof value !== 'object') return value;
    const result = {};
    for (const [key, v] of Object.entries(value)) {
        if (isBookkeeping(key)) continue;
        result[key] = key === 'id' && ('slug' in value || 'name' in value) ? identity(value) : stripIds(v);
    }
    return result;
}

// --- GeoJSON: the one place that says which slug a drawn id belongs to. ----

const slugOfDrawnId = new Map();
for (const file of files.filter(f => /^geojson\..+\.json$/.test(f))) {
    const geoJson = read(file);
    const lines = geoJson.features
        .map(feature => {
            const {id, ...properties} = feature.properties;
            slugOfDrawnId.set(id, properties.slug);
            return {properties, geometry: feature.geometry};
        })
        .sort(byKey(feature => feature.properties.slug))
        .map(feature => JSON.stringify(feature));
    fs.writeFileSync(path.join(outDir, file.replace(/\.json$/, '.jsonl')), lines.join('\n') + '\n');
}
/**
 * The array key holding the drawn entries. Snapshots from before the polity
 * rename call it `cultures`; normalise those with `--rename cultures=polities`.
 */
const drawnKey = renames.get('cultures') ?? 'polities';

// Some map entries carry only an id: those of the federations and regions maps.
// Not all of them have a feature (a polity too small to draw has none), but
// the taxonomy maps list every entry with its slug, so they fill the gaps.
for (const file of files.filter(f => /^map\..+\.json$/.test(f))) {
    for (const entry of read(file)[drawnKey]) {
        if (entry.slug !== undefined) slugOfDrawnId.set(entry.id, entry.slug);
    }
}
if (slugOfDrawnId.size === 0) {
    console.error(`${inDir} holds nothing to resolve drawn ids with.`);
    process.exit(1);
}

// --- Map payloads. ----------------------------------------------------------

for (const file of files.filter(f => /^map\..+\.json$/.test(f))) {
    const map = read(file);

    // Group and subgroup ids come from different tables, so they get separate lookups.
    const groupIdentity = new Map(map.groups.map(group => [group.id, identity(group)]));
    const subGroupIdentity = new Map(
        map.groups.flatMap(group => group.subGroups ?? []).map(subGroup => [subGroup.id, identity(subGroup)])
    );
    const resolve = (lookup, kind) => id => {
        if (!lookup.has(id)) throw new Error(`${file}: ${kind} id ${id} is not among the groups`);
        return lookup.get(id);
    };

    const groups = map.groups
        .map(({id, subGroups, ...group}) => ({
            ...stripIds(group),
            subGroups: (subGroups ?? []).map(({id: _, ...subGroup}) => stripIds(subGroup)).sort(byKey(identity)),
        }))
        .sort(byKey(identity));

    const drawn = map[drawnKey]
        .map(({id, slug, groups: groupIds, subGroups: subGroupIds, ...entry}) => {
            if (!slugOfDrawnId.has(id) && slug === undefined) throw new Error(`${file}: drawn id ${id} has no slug`);
            const result = {slug: slug ?? slugOfDrawnId.get(id), ...stripIds(entry)};
            if (groupIds !== undefined) result.groups = groupIds.map(resolve(groupIdentity, 'group')).sort();
            if (subGroupIds !== undefined) result.subGroups = subGroupIds.map(resolve(subGroupIdentity, 'subgroup')).sort();
            return result;
        })
        .sort(byKey(entry => entry.slug));

    write(file, {...stripIds({...map, groups: undefined, [drawnKey]: undefined}), groups, [drawnKey]: drawn});
}

// --- Detail pages. ----------------------------------------------------------

let details = 0;
for (const file of files.filter(f => /^detail\..+\.json$/.test(f))) {
    write(file, stripIds(read(file)));
    details++;
}

console.log(`normalised ${files.length} files (${details} detail pages) into ${outDir}`);
