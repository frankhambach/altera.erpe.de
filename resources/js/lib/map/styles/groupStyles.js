import {contrastingTextColor, GROUP_TINT, SUB_GROUP_TINT, tint} from '@/lib/map/styles/colors';

/**
 * Stylesheet colouring every territory by the group it belongs to.
 *
 * The map highlights by toggling `active-g<id>` / `active-sg<id>` classes on
 * the container, so these rules are what actually paint a hover: a washed-out
 * tint for the whole family, a stronger tint for the hovered subgroup, and the
 * full colour for the territory under the pointer. `active-g-all` is the
 * "show all groups" switch and paints every family at once.
 *
 * Returns a single CSS string, or '' when there is nothing to colour.
 */
export function buildGroupStyles(groups) {
    if (!groups || groups.length === 0) return '';

    return groups.map(group => {
        const groupColor = tint(group.color, GROUP_TINT);
        const activeGroupStyle = `.active-g${group.id} path.g${group.id}, .active-g-all path.g${group.id} { fill: ${groupColor}; }`;

        const subGroupColor = tint(group.color, SUB_GROUP_TINT);
        const activeSubGroupStyle = group.subGroups
            .map(subGroup => `.active-sg${subGroup.id} path.g${group.id}.sg${subGroup.id}`)
            .join(', ') + ` { fill: ${subGroupColor}; }`;

        const activeTerritoryStyle = `.active-g${group.id} path.g${group.id}:hover { fill: #${group.color} }`;

        const textColor = contrastingTextColor(group.color);
        const tooltipStyle = `.tooltip.g${group.id} .state-name .territory-name { background-color: #${group.color}; color: ${textColor}; } `
            + `.tooltip.g${group.id} .state-name .country-name { background-color: #${group.color}7F; color: ${textColor}; } `
            + `.tooltip.g${group.id} .arrow { border-bottom-color: #${group.color}; } `
            + `.tooltip.g${group.id} .details { border-color: #${group.color}; }`;

        return `${activeGroupStyle} ${activeSubGroupStyle} ${activeTerritoryStyle} ${tooltipStyle}`;
    }).join('\n');
}
