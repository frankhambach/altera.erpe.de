/**
 * Class names that drive map colouring.
 *
 * Territories and labels carry `g<id>` / `sg<id>` classes naming the groups
 * they belong to. Highlighting happens by toggling matching `active-g<id>` /
 * `active-sg<id>` classes on the map container, which the generated
 * stylesheet turns into fills. See lib/map/styles/groupStyles.
 */

/**
 * The group ids a culture belongs to.
 *
 * Some aspects state the groups directly; the rest derive them from the
 * culture's subgroups.
 */
export function getGroupIds(culture, groupIdsBySubGroupId) {
    if (!culture) {
        return [];
    }

    return culture.groups
        ? culture.groups
        : culture.subGroups.map(id => groupIdsBySubGroupId.get(id)).filter(Boolean);
}

function groupTokens(culture, groupIdsBySubGroupId, prefix) {
    return getGroupIds(culture, groupIdsBySubGroupId).map(groupId => prefix + groupId).join(' ');
}

function subGroupTokens(culture, prefix) {
    return culture.subGroups.map(subGroupId => prefix + subGroupId).join(' ');
}

/** Classes for one territory path, including `current` for the selected one. */
export function territoryClasses(feature, {culturesById, groupIdsBySubGroupId, currentSlug}) {
    const culture = culturesById.get(feature.properties.id);
    if (!culture) {
        return 'territory';
    }

    const currentClass = feature.properties.slug === currentSlug ? 'current' : '';

    return `territory ${groupTokens(culture, groupIdsBySubGroupId, 'g')} ${subGroupTokens(culture, 'sg')} ${currentClass}`;
}

/** Classes for one territory label. */
export function labelClasses(feature, {culturesById, groupIdsBySubGroupId}) {
    const culture = culturesById.get(feature.properties.id);
    if (!culture) {
        return 'label';
    }

    return `label ${groupTokens(culture, groupIdsBySubGroupId, 'g')} ${subGroupTokens(culture, 'sg')}`;
}

/** The `active-*` classes that highlight everything sharing a culture's groups. */
export function highlightClasses(culture, groupIdsBySubGroupId) {
    return `${groupTokens(culture, groupIdsBySubGroupId, 'active-g')} ${subGroupTokens(culture, 'active-sg')}`;
}

/**
 * Remove highlight classes from a container's class list.
 *
 * `active-g-all` survives: it is the "show all groups" switch, which React
 * owns, not a hover highlight.
 */
export function stripActiveClasses(className) {
    return className
        .trim()
        .split(' ')
        .filter(name => (!name.startsWith('active-g') || name === 'active-g-all') && !name.startsWith('active-sg'))
        .join(' ');
}
