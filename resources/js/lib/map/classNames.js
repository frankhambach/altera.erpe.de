/**
 * Class names that drive map colouring.
 *
 * Polities and labels carry `g<id>` / `sg<id>` classes naming the groups
 * they belong to. Highlighting happens by toggling matching `active-g<id>` /
 * `active-sg<id>` classes on the map container, which the generated
 * stylesheet turns into fills. See lib/map/styles/groupStyles.
 */

/**
 * The group ids a polity belongs to.
 *
 * Some dimensions state the groups directly; the rest derive them from the
 * polity's subgroups.
 */
export function getGroupIds(polity, groupIdsBySubGroupId) {
    if (!polity) {
        return [];
    }

    return polity.groups
        ? polity.groups
        : polity.subGroups.map(id => groupIdsBySubGroupId.get(id)).filter(Boolean);
}

function groupTokens(polity, groupIdsBySubGroupId, prefix) {
    return getGroupIds(polity, groupIdsBySubGroupId).map(groupId => prefix + groupId).join(' ');
}

function subGroupTokens(polity, prefix) {
    return polity.subGroups.map(subGroupId => prefix + subGroupId).join(' ');
}

/** Classes for one polity path, including `current` for the selected one. */
export function polityClasses(feature, {politiesById, groupIdsBySubGroupId, currentSlug}) {
    const polity = politiesById.get(feature.properties.id);
    if (!polity) {
        return 'polity';
    }

    const currentClass = feature.properties.slug === currentSlug ? 'current' : '';

    return `polity ${groupTokens(polity, groupIdsBySubGroupId, 'g')} ${subGroupTokens(polity, 'sg')} ${currentClass}`;
}

/** Classes for one polity label. */
export function labelClasses(feature, {politiesById, groupIdsBySubGroupId}) {
    const polity = politiesById.get(feature.properties.id);
    if (!polity) {
        return 'label';
    }

    return `label ${groupTokens(polity, groupIdsBySubGroupId, 'g')} ${subGroupTokens(polity, 'sg')}`;
}

/** The `active-*` classes that highlight everything sharing a polity's groups. */
export function highlightClasses(polity, groupIdsBySubGroupId) {
    return `${groupTokens(polity, groupIdsBySubGroupId, 'active-g')} ${subGroupTokens(polity, 'active-sg')}`;
}
