import {cartesian} from '@/lib/map/styles/cartesian';
import {
    createBorderKeyframes,
    createKeyframes,
    cycleDuration
} from '@/lib/map/styles/keyframes';
import {
    DEFAULT_TERRITORY_COLOR,
    GROUP_TINT,
    SUB_GROUP_TINT,
    tint
} from '@/lib/map/styles/colors';

/** Width of one stripe, in user-space units, inside a multi-group pattern. */
const STRIPE_WIDTH = 6;

/**
 * Patterns and rules for territories that belong to more than one group.
 *
 * A territory with several groups cannot take one flat fill, so it is painted
 * with a diagonal stripe pattern instead. Each group independently sits in one
 * of three highlight states (idle, family hovered, subgroup hovered), so every
 * combination of those states needs its own pattern and its own rule: the
 * cartesian product below enumerates them.
 *
 * Also emits keyframes so a multi-group tooltip cycles through its members'
 * colours rather than having to pick one.
 *
 * @param multiGroups  arrays of subgroup ids, one per distinct combination
 * @param groups       all groups, for colour lookup
 * @param subGroupToFamily  subgroup id -> parent group
 * @returns `{patterns, css}` — pattern descriptors to render as SVG `<pattern>`
 *          elements, and the stylesheet that references them by id.
 */
export function buildMultiGroupStyles({multiGroups, groups, subGroupToFamily}) {
    if (!multiGroups || multiGroups.length === 0) {
        return {patterns: [], css: ''};
    }

    const groupsById = new Map((groups || []).map(group => [group.id, group]));
    const patterns = new Map();
    const styleLines = [];

    multiGroups.forEach(multiGroup => {
        const subGroupsByGroup = Object.groupBy(multiGroup, subGroupId => subGroupToFamily.get(subGroupId)?.id);
        const groupIds = Object.keys(subGroupsByGroup).map(Number).filter(Boolean).sort();

        const baseSelector = 'path' + multiGroup.map(subGroupId => `.sg${subGroupId}`).join('');

        // Per group: the highlight states it can be in, and the stripe colour each implies.
        const stripes = groupIds.map(groupId => {
            const group = groupsById.get(Number(groupId));

            return [
                {
                    selector: '',
                    patternName: 'd',
                    color: DEFAULT_TERRITORY_COLOR
                },
                {
                    selector: `.active-g${groupId}`,
                    patternName: `g${groupId}`,
                    color: tint(group.color, GROUP_TINT)
                },
                ...subGroupsByGroup[groupId].map(subGroupId => ({
                    selector: `.active-sg${subGroupId}`,
                    patternName: `sg${groupId}`,
                    color: tint(group.color, SUB_GROUP_TINT)
                }))
            ];
        });

        cartesian(stripes).forEach(combination => {
            const selector = combination.map(stripe => stripe.selector).join('');
            const patternName = combination.map(stripe => stripe.patternName).join('-');

            // TODO: only skips the all-idle combination for exactly three groups;
            // 'd-d' and 'd-d-d-d' still emit a redundant all-default pattern.
            if (patternName === 'd-d-d') return;

            patterns.set(patternName, {
                key: patternName,
                colors: combination.map(stripe => stripe.color),
                stripeWidth: STRIPE_WIDTH,
                patternWidth: combination.length * STRIPE_WIDTH
            });

            if (combination.some(stripe => stripe.selector.startsWith('.active-g'))) {
                // The same pattern also applies under the "show all groups" switch.
                const alternativeSelector = combination
                    .map(stripe => stripe.selector.startsWith('.active-g') ? '.active-g-all' : stripe.selector)
                    .join('');
                styleLines.push(`${selector} ${baseSelector}, ${alternativeSelector} ${baseSelector} { fill: url(#mg-${patternName}); }`);
            } else {
                styleLines.push(`${selector} ${baseSelector} { fill: url(#mg-${patternName}); }`);
            }
        });

        // Full-colour pattern, used for the territory directly under the pointer
        // and as the palette the tooltip animates through.
        const key = groupIds.map(groupId => `t${groupId}`).join('-');
        if (!key || patterns.has(key)) return;

        const colors = groupIds.map(groupId => groupsById.get(groupId)?.color
            ? `#${groupsById.get(groupId).color}`
            : DEFAULT_TERRITORY_COLOR);

        patterns.set(key, {
            key,
            colors,
            stripeWidth: STRIPE_WIDTH,
            patternWidth: colors.length * STRIPE_WIDTH
        });

        const groupSelector = groupIds.map(groupId => `.g${groupId}`).join('');
        const activeSelector = groupIds.map(groupId => `.active-g${groupId}`).join('');
        styleLines.push(`${activeSelector} path${groupSelector}:hover { fill: url(#mg-${key}); }`);

        const duration = cycleDuration(colors.length);
        const suffix = groupIds.join('-');

        const territoryNameKeyframes = `kftn${suffix}`;
        styleLines.push(createKeyframes(territoryNameKeyframes, colors));
        styleLines.push(`.tooltip${groupSelector} .state-name .territory-name { animation: ${territoryNameKeyframes} ${duration}s infinite; }`);

        const countryNameKeyframes = `kfcn${suffix}`;
        styleLines.push(createKeyframes(countryNameKeyframes, colors, '7F'));
        styleLines.push(`.tooltip${groupSelector} .state-name .country-name { animation: ${countryNameKeyframes} ${duration}s infinite; }`);

        const arrowKeyframes = `kfa${suffix}`;
        styleLines.push(createBorderKeyframes(arrowKeyframes, colors, 'border-bottom-color'));
        styleLines.push(`.tooltip${groupSelector} .arrow { animation: ${arrowKeyframes} ${duration}s infinite; }`);

        const detailsKeyframes = `kfd${suffix}`;
        styleLines.push(createBorderKeyframes(detailsKeyframes, colors, 'border-color'));
        styleLines.push(`.tooltip${groupSelector} .details { animation: ${detailsKeyframes} ${duration}s infinite; }`);
    });

    return {patterns: [...patterns.values()], css: styleLines.join('\n')};
}
