import {useEffect, useMemo} from 'react';
import {Head} from '@inertiajs/inertia-react';
import './ExploreMap.css';
import Globe from "@/Components/Globe";
import {buildGroupStyles} from '@/lib/map/styles/groupStyles';
import {buildMultiGroupStyles} from '@/lib/map/styles/multiGroupStyles';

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

    // Distinct combinations of subgroups held by territories in more than one group.
    const multiGroups = useMemo(() => {
        const byKey = new Map();
        cultures
            .filter(culture => culture.subGroups.length > 1)
            .forEach(culture => {
                const subGroupIds = culture.subGroups.slice().sort();
                byKey.set(subGroupIds.join('-'), subGroupIds);
            });
        return [...byKey.values()];
    }, [cultures]);

    const groupStyles = useMemo(() => buildGroupStyles(groups), [groups]);

    const {patterns: multiPatterns, css: multiPatternStyle} = useMemo(
        () => buildMultiGroupStyles({multiGroups, groups, subGroupToFamily}),
        [multiGroups, groups, subGroupToFamily]
    );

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
            {multiPatterns.length > 0 ? (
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
