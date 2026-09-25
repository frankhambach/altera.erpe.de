/**
 * Index builders for the map's reference data.
 *
 * Each returns a fresh Map, so callers are expected to memoise them against
 * the props they were built from. `territories` may be null while the GeoJSON
 * is still loading; the territory lookups then come back empty.
 */

export function buildCulturesById(cultures) {
    return new Map(cultures.map(culture => [culture.id, culture]));
}

export function buildGroupsById(groups) {
    return new Map(groups.map(group => [group.id, group]));
}

/** subgroup id -> the id of the group that contains it. */
export function buildGroupIdsBySubGroupId(groups) {
    return new Map(groups.flatMap(group => group.subGroups.map(subGroup => [subGroup.id, group.id])));
}

export function buildTerritoriesById(territories) {
    return new Map(territories?.map(territory => [territory.properties.id, territory]));
}

export function buildTerritoriesBySlug(territories) {
    return new Map(territories?.map(territory => [territory.properties.slug, territory]));
}

/** Territories as `{name, slug}`, sorted by name, for the lookup dropdown. */
export function buildCountryList(territories) {
    if (!territories) return [];

    return territories
        .map(territory => ({
            name: territory.properties.name,
            slug: territory.properties.slug
        }))
        .sort((a, b) => a.name.localeCompare(b.name));
}
