/**
 * Index builders for the map's reference data.
 *
 * Each returns a fresh Map, so callers are expected to memoise them against
 * the props they were built from. `features` may be null while the GeoJSON
 * is still loading; the feature lookups then come back empty.
 */

export function buildPolitiesById(polities) {
    return new Map(polities.map(polity => [polity.id, polity]));
}

export function buildGroupsById(groups) {
    return new Map(groups.map(group => [group.id, group]));
}

/** subgroup id -> the id of the group that contains it. */
export function buildGroupIdsBySubGroupId(groups) {
    return new Map(groups.flatMap(group => group.subGroups.map(subGroup => [subGroup.id, group.id])));
}

export function buildFeaturesById(features) {
    return new Map(features?.map(feature => [feature.properties.id, feature]));
}

export function buildFeaturesBySlug(features) {
    return new Map(features?.map(feature => [feature.properties.slug, feature]));
}

/** The drawn polities as `{name, slug}`, sorted by name, for the lookup dropdown. */
export function buildPolityList(features) {
    if (!features) return [];

    return features
        .map(feature => ({
            name: feature.properties.name,
            slug: feature.properties.slug
        }))
        .sort((a, b) => a.name.localeCompare(b.name));
}
