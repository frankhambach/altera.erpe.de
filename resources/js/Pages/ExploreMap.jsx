import {useEffect, useMemo} from 'react';
import {Head} from '@inertiajs/inertia-react';
import pSBC from 'shade-blend-color';
import './ExploreMap.css';
import Globe from "@/Components/Globe";

export default function ExploreMap({ map: { groups, cultures = [], aspect = '' }, country }) {
    const state = useMemo(() => {
        switch (country?.stateType) {
            case 'federated_state':
                return country.federatedState;
            case 'unitary_state':
                return country.unitaryState;
            case 'dependency':
                return country.dependency;
        }
    }, [country]);

    document.title = (state ? state.name.name + ' - ' : '') + `Explore Altera by ${aspect.charAt(0).toUpperCase() + aspect.slice(1)}`;
    useEffect(() => {
        document.title = (state ? state.name.name + ' - ' : '') + `Explore Altera by ${aspect.charAt(0).toUpperCase() + aspect.slice(1)}`;
    }, [aspect, state]);

    // Build a lookup from subgroup id -> parent group (family)
    const subGroupToFamily = useMemo(() => {
        const m = new Map();
        (groups || []).forEach(g => {
            (g.subGroups || []).forEach(sg => {
                m.set(sg.id, g);
            });
        });
        return m;
    }, [groups]);

    const multiGroups = useMemo(() => new Map(cultures.filter(culture => culture.subGroups.length > 1).map(culture => culture.subGroups.slice().sort()).map(subGroupIds => [subGroupIds.join('-'), subGroupIds]).values()), [cultures]);

    // https://stackoverflow.com/questions/3942878/how-to-decide-font-color-in-white-or-black-depending-on-background-color
    function getContrastingTextColor(color) {
        var red = parseInt(color.substring(0, 2), 16);
        var green = parseInt(color.substring(2, 4), 16);
        var blue = parseInt(color.substring(4, 6), 16);
        return (red * 0.299 + green * 0.587 + blue * 0.114) > 186 ? '#000000' : '#ffffff';
    }

// Build a memoized CSS string for groups (React-driven, no direct DOM writes)
    const groupStyles = useMemo(() => {
        if (!groups || groups.length === 0) return '';

        var defaultColor = '#EBF3F9';
        return groups.map(group => {
            var groupColor = pSBC(0.666, `#${group.color}`, defaultColor);
            var activeGroupStyle = `.active-g${group.id} path.g${group.id}, .active-g-all path.g${group.id} { fill: ${groupColor}; }`;
            var subGroupColor = pSBC(0.333, `#${group.color}`, defaultColor);
            var activeSubGroupStyle = group.subGroups.map(subgGroup => `.active-sg${subgGroup.id} path.g${group.id}.sg${subgGroup.id}`).join(', ') + ` { fill: ${subGroupColor}; }`;
            var activeTerritoryStyle = `.active-g${group.id} path.g${group.id}:hover { fill: #${group.color} }`;

            var textColor = getContrastingTextColor(group.color);
            var tooltipStyle = `.tooltip.g${group.id} .state-name .territory-name { background-color: #${group.color}; color: ${textColor}; } .tooltip.g${group.id} .state-name .country-name { background-color: #${group.color}7F; color: ${textColor}; } .tooltip.g${group.id} .arrow { border-bottom-color: #${group.color}; } .tooltip.g${group.id} .details { border-color: #${group.color}; }`;

            //var labelColor = pSBC(0.5, `#${group.color}`, '#000000');
            //var labelStyle = `.active-g${group.id} text.g${group.id} { fill: ${labelColor}; }`;

            return `${activeGroupStyle} ${activeSubGroupStyle} ${activeTerritoryStyle} ${tooltipStyle}`;//  ${labelStyle}
        }).join('\n');
    }, [groups]);

    // Helper to compute cartesian product of arrays (for pattern combinations)
    function cartesian(arrays) {
        return arrays.reduce((acc, curr) => {
            const res = [];
            acc.forEach(a => {
                curr.forEach(c => {
                    res.push([...a, c]);
                });
            });
            return res;
        }, [[]]);
    }

    const multiGroupColorSeconds = 2;
    const multiGroupTransitionSeconds = 0.5;

    function createKeyframes(name, colors, alpha = '') {
        const secondPercentage = 100 / (colors.length * (multiGroupColorSeconds + multiGroupTransitionSeconds));
        colors = colors.map(color => { return { backgroundColor: color, textColor: getContrastingTextColor(color.substring(1)) } });
        const keyframes = colors.map((color, index) => `${index * secondPercentage * (multiGroupColorSeconds + multiGroupTransitionSeconds)}% { background-color: ${color.backgroundColor}${alpha}; color: ${color.textColor}; } ${index * secondPercentage * (multiGroupColorSeconds + multiGroupTransitionSeconds) + secondPercentage * multiGroupColorSeconds}% { background-color: ${color.backgroundColor}${alpha}; color: ${color.textColor}; }`);
        keyframes.push(`100% { background-color: ${colors[0].backgroundColor}${alpha}; color: ${colors[0].textColor}; }`);
        return `@keyframes ${name} {${keyframes.join(' ')}}`;
    }

    function createBorderKeyframes(name, colors, propertyName) {
        const secondPercentage = 100 / (colors.length * (multiGroupColorSeconds + multiGroupTransitionSeconds));
        const keyframes = colors.map((color, index) => `${index * secondPercentage * (multiGroupColorSeconds + multiGroupTransitionSeconds)}% { ${propertyName}: ${color}; } ${index * secondPercentage * (multiGroupColorSeconds + multiGroupTransitionSeconds) + secondPercentage * multiGroupColorSeconds}% { ${propertyName}: ${color}; }`);
        keyframes.push(`100% { ${propertyName}: ${colors[0]}; }`);
        return `@keyframes ${name} {${keyframes.join(' ')}}`;
    }

    // Build SVG stripe patterns for multiGroups and a small stylesheet mapping .multi-{key} to the pattern
    const { multiPatterns, multiPatternStyle } = useMemo(() => {
        if (!multiGroups || multiGroups.length === 0) return { multiPatterns: [], multiPatternStyle: '' };

        // map group id -> group for color lookup
        const groupMap = new Map((groups || []).map(g => [g.id, g]));
        const defaultColor = '#EBF3F9';
        const patterns = new Map();
        const styleLines = [];

        multiGroups.forEach(multiGroup => {
            const subGroupsByGroup = Object.groupBy(multiGroup, subGroupId => subGroupToFamily.get(subGroupId)?.id);
            const groupIds = Object.keys(subGroupsByGroup).map(Number).filter(Boolean).sort();

            const baseSelector = 'path' + multiGroup.map(subGroupId => `.sg${subGroupId}`).join('');
            const stripes = groupIds.map(groupId=> {
                var group = groupMap.get(Number(groupId));
                return [{
                    'selector': '',
                    'patternName': `d`,
                    'color': defaultColor,
                },
                    {
                        'selector': `.active-g${groupId}`,
                        'patternName': `g${groupId}`,
                        'color': pSBC(0.666, `#${group.color}`, defaultColor),
                    },
                    ...subGroupsByGroup[groupId].map(subGroupId => {
                        return {
                            'selector': `.active-sg${subGroupId}`,
                            'patternName': `sg${groupId}`,
                            'color': pSBC(0.333, `#${group.color}`, defaultColor),
                        }
                    })];
            });

            cartesian(stripes).forEach(combination => {
                const selector = combination.map(c => c.selector).join('');
                const patternName = combination.map(c => c.patternName).join('-');
                if (patternName === 'd-d-d') return; // skip the all-default combination
                patterns.set(patternName, { key: patternName, colors: combination.map(c => c.color), stripeWidth: 6, patternWidth: combination.length * 6 });
                if (combination.some(c => c.selector.startsWith('.active-g'))) {
                    const alternativeSelector = combination.map(c => c.selector.startsWith('.active-g') ? '.active-g-all' : c.selector).join('');
                    styleLines.push(`${selector} ${baseSelector}, ${alternativeSelector} ${baseSelector} { fill: url(#mg-${patternName}); }`);
                } else {
                    styleLines.push(`${selector} ${baseSelector} { fill: url(#mg-${patternName}); }`);
                }
            });

            // multiGroup is an array of subgroup ids (genus ids)
            const key = groupIds.map(groupId => `t${groupId}`).join('-');
            if (!key || patterns.has(key)) return;

            // derive parent group ids and colors in the same order
            //const groupIds = [...new Set(multiGroup.map(subGroupId => subGroupToFamily.get(subGroupId)?.id).filter(Boolean))].sort();
            const colors = groupIds.map(groupId => groupMap.get(groupId)?.color ? `#${groupMap.get(groupId).color}` : defaultColor);

            // stripe width: 6px per stripe
            const stripeWidth = 6;
            const patternWidth = colors.length * stripeWidth;

            patterns.set(key, { key, colors, stripeWidth, patternWidth });

            // create a CSS rule to apply the pattern to elements with class .multi-{key}
            // .active-g1 .g1.g2 { fill: url(#mg-a1-i2); }
            styleLines.push(`${groupIds.map(groupId => `.active-g${groupId}`).join('')} path${groupIds.map(groupId => `.g${groupId}`).join('')}:hover { fill: url(#mg-${key}); }`);

            const territoryNameKeyFramesName = 'kftn' + groupIds.join('-');
            styleLines.push(createKeyframes(territoryNameKeyFramesName, colors));
            styleLines.push(`.tooltip${groupIds.map(groupId => `.g${groupId}`).join('')} .state-name .territory-name { animation: ${territoryNameKeyFramesName} ${colors.length * (multiGroupColorSeconds + multiGroupTransitionSeconds)}s infinite; }`);

            const countryNameKeyFramesName = 'kfcn' + groupIds.join('-');
            styleLines.push(createKeyframes(countryNameKeyFramesName, colors, '7F'));
            styleLines.push(`.tooltip${groupIds.map(groupId => `.g${groupId}`).join('')} .state-name .country-name { animation: ${countryNameKeyFramesName} ${colors.length * (multiGroupColorSeconds + multiGroupTransitionSeconds)}s infinite; }`);

            const arrowKeyFramesName = 'kfa' + groupIds.join('-');
            styleLines.push(createBorderKeyframes(arrowKeyFramesName, colors, 'border-bottom-color'));
            styleLines.push(`.tooltip${groupIds.map(groupId => `.g${groupId}`).join('')} .arrow { animation: ${arrowKeyFramesName} ${colors.length * (multiGroupColorSeconds + multiGroupTransitionSeconds)}s infinite; }`);

            const detailsKeyFramesName = 'kfd' + groupIds.join('-');
            styleLines.push(createBorderKeyframes(detailsKeyFramesName, colors, 'border-color'));
            styleLines.push(`.tooltip${groupIds.map(groupId => `.g${groupId}`).join('')} .details { animation: ${detailsKeyFramesName} ${colors.length * (multiGroupColorSeconds + multiGroupTransitionSeconds)}s infinite; });`);
        });

        return { multiPatterns: [...patterns.values()], multiPatternStyle: styleLines.join('\n') };
    }, [multiGroups, groups, subGroupToFamily]);

    return (
        <>
            <Head>
                <link rel="preconnect" href="https://fonts.googleapis.com"/>
                <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin/>
                <link
                    href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300..700;1,300..700&family=Open+Sans:ital,wght@0,300..800;1,300..800&display=swap"
                    rel="stylesheet"/>
            </Head>
            {/* Inject group styles via React rather than mutating the head with D3 */}
            {groupStyles ? <style>{groupStyles}</style> : null}
            {multiPatternStyle ? <style>{multiPatternStyle}</style> : null}
            {/* invisible SVG defs for multi-group stripe patterns */}
            {multiPatterns && multiPatterns.length > 0 ? (
                <svg style={{position: 'absolute', width: 0, height: 0}} aria-hidden="true">
                    <defs>
                        {multiPatterns.map(p => (
                            <pattern id={`mg-${p.key}`} key={p.key} patternUnits="userSpaceOnUse" width={p.patternWidth}
                                     height={p.stripeWidth} patternTransform="rotate(45)">
                                {p.colors.map((color, i) => (
                                    <rect key={i} x={i * p.stripeWidth} y={0} width={p.stripeWidth}
                                          height={p.stripeWidth} fill={color}/>
                                ))}
                            </pattern>
                        ))}
                    </defs>
                </svg>
            ) : null}
            <Globe aspect={aspect} cultures={cultures} groups={groups} country={country}></Globe>
        </>
    );
}
