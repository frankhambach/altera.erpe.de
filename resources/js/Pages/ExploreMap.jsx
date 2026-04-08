import React, {useEffect, useRef, useState} from 'react';
import { Head } from '@inertiajs/inertia-react';
import { Inertia } from '@inertiajs/inertia';
import * as d3 from "d3";
import * as turf from "@turf/rewind";
import pSBC from 'shade-blend-color';
import './ExploreMap.css';
import Globe from "@/Components/Globe";

export default function ExploreMap({ groups, cultures = [], states: initialStates = [], aspect = '' }) {
    const mapRef = useRef(null);
    const svgRef = useRef(null);
    const countriesRef = useRef(null);
    const projectionRef = useRef(null);
    const pathRef = useRef(null);
    const globeRef = useRef(null);
    const tooltipRef = useRef(null);
    const tooltipAnimationFrameRef = useRef(null);
    const tooltipTimeoutRef = useRef(null);
    const zoomRef = useRef(null);
    const rotateRef = useRef(null);

    const [activeGroups, setActiveGroups] = useState([]);
    const [activeTerritory, setActiveTerritory] = useState(null);
    const [activeSubGroups, setActiveSubGroups] = useState([]);
    const [states, setStates] = useState(initialStates || []);
    // UI: detail panel
    const [panelVisible, setPanelVisible] = useState(false);
    const [panelData, setPanelData] = useState(null);
    const panelVisibleRef = useRef(panelVisible);
    useEffect(() => { panelVisibleRef.current = panelVisible; }, [panelVisible]);
    //const [multiGroups, setMultiGroups] = useState([]);

    const [geoData, setGeoData] = useState(null);

    const [loading, setLoading] = useState(false);

    const rotationRef = useRef([0, 0, 0]);
    const scaleRef = useRef(1);

    const initialScale = 500;
    const maxScaleFactor = 5;

    function render() {
        projectionRef.current
            .rotate(rotationRef.current)
            .scale(baseScale * scaleRef.current);

        d3.select(svgRef.current)
            .selectAll("path")
            .attr("d", path);
    }

    function moveTooltip(tooltip, event) {
        if (tooltipAnimationFrameRef.current) {
            cancelAnimationFrame(tooltipAnimationFrameRef.current);
        }

        tooltipAnimationFrameRef.current = requestAnimationFrame(() => {
            const padding = 8;
            const tooltipRectangle = tooltip.getBoundingClientRect();
            const viewportWidth = window.innerWidth;
            const viewportHeight = window.innerHeight;
            let left = event.pageX - tooltipRectangle.width / 2;
            let top = event.pageY + 30;

            if (left + tooltipRectangle.width + padding > viewportWidth) {
                left = viewportWidth - tooltipRectangle.width - padding;
            }

            if (left < padding) {
                left = padding;
            }
            if (top + tooltipRectangle.height + padding > viewportHeight) {
                top = viewportHeight - tooltipRectangle.height - padding;
            }

            if (top < padding) {
                top = padding;
            }

            tooltip.style.left = left + 'px';
            tooltip.style.top = top + 'px';
            tooltipAnimationFrameRef.current = null;
        });
    }

// show tooltip and schedule position update via rAF
    function showTooltipAt(event) {
        const tooltip = tooltipRef.current;
        if (!tooltip){
            return;
        }

        // clear any pending hide timeout
        if (tooltipTimeoutRef.current) {
            clearTimeout(tooltipTimeoutRef.current);
            tooltipTimeoutRef.current = null;
        }

        tooltip.style.visibility = 'visible';
        tooltip.style.opacity = '1';
        tooltip.setAttribute('aria-hidden', 'false');

        moveTooltip(tooltip, event);
    }

    // move tooltip to follow pointer (throttled)
    function moveTooltipTo(event) {
        const tooltip = tooltipRef.current;
        if (!tooltip || tooltip.style.visibility === 'hidden') {
            return;
        }

        moveTooltip(tooltip, event);
    }

    function hideTooltip() {
        const tooltip = tooltipRef.current;
        if (!tooltip) {
            return;
        }

        // fade out using opacity; after transition, hide visibility
        tooltip.style.opacity = '0';
        tooltip.setAttribute('aria-hidden', 'true');
        if (tooltipTimeoutRef.current) {
            clearTimeout(tooltipTimeoutRef.current);
        }

        tooltipTimeoutRef.current = setTimeout(() => {
            if (tooltip)
            {
                tooltip.style.visibility = 'hidden';
            }

            tooltipTimeoutRef.current = null;
        }, 220); // slightly longer than CSS transition

        setActiveTerritory(null);
        setActiveGroups([]);
        setActiveSubGroups([]);
        if (tooltipAnimationFrameRef.current) {
            cancelAnimationFrame(tooltipAnimationFrameRef.current);
            tooltipAnimationFrameRef.current = null;
        }
    }

    // Build a lookup from subgroup id -> parent group (family)
    const subGroupToFamily = React.useMemo(() => {
        const m = new Map();
        (groups || []).forEach(g => {
            (g.subGroups || []).forEach(sg => {
                m.set(sg.id, g);
            });
        });
        return m;
    }, [groups]);

    // quick lookup of cultures (preloaded without geometries) by id
    const culturesMap = React.useMemo(() => new Map(cultures.map(culture => [culture.id, culture])), [cultures]);
    const multiGroups = React.useMemo(() => new Map(cultures.filter(culture => culture.subGroups.length > 1).map(culture => culture.subGroups.slice().sort()).map(subGroupIds => [subGroupIds.join('-'), subGroupIds]).values()), [cultures]);

    // ref that always points to the latest culturesMap so event handlers (closures) can read fresh data
    const culturesMapRef = useRef(culturesMap);
    useEffect(() => {
        culturesMapRef.current = culturesMap;
    }, [culturesMap]);

    // fly-to animation: rotate/scale/translate projection to center a feature, optionally show panel
    function flyToCulture(cultureId, showPanel = true) {
        const state = states.find(s => s.id === cultureId);
        if (!state || !state.geometry || !projectionRef.current || !countriesRef.current || !svgRef.current) return;

        const geom = turf.rewind(state.geometry.land, { reverse: true });
        console.log(geom);
        const centroid = d3.geoCentroid(geom) || [0, 0];

        const proj = projectionRef.current;
        const startRotate = proj.rotate();
        const startScale = proj.scale();
        const startTranslate = proj.translate ? proj.translate() : [document.body.getBoundingClientRect().width / 2, document.body.getBoundingClientRect().height / 2];

        const width = document.body.getBoundingClientRect().width;
        const height = document.body.getBoundingClientRect().height;

        const targetRotate = [-centroid[0], -centroid[1]];
        const targetTranslate = startTranslate;
        //const targetTranslate = [width / 2, showPanel ? height / 3 : height / 2];

        // compute a target scale that fits the geometry into the available area
        //const targetScale = startScale;
        const tmp = proj.copy ? proj.copy() : d3.geoOrthographic();
        tmp.rotate([targetRotate[0], targetRotate[1]]).translate([targetTranslate[0], targetTranslate[1]]).scale(startScale);
        const tmpPath = d3.geoPath().projection(tmp);
        /*const b = tmpPath.bounds(geom);
        const dx = Math.max(1, Math.abs(b[1][0] - b[0][0]));
        const dy = Math.max(1, Math.abs(b[1][1] - b[0][1]));*/
        const [[x0, y0], [x1, y1]] = tmpPath.bounds(geom);
        const dx = x1 - x0;
        const dy = y1 - y0;
        const targetK = Math.min(maxScaleFactor, Math.min(width / dx, height / dy) * 0.8);// / initialScale;

        const padding = 40;
        const availW = width - padding;
        const availH = (showPanel ? height / 3 : height) - padding;
        const scaleFactor = Math.min(availW / dx, availH / dy);
        const targetScale = Math.max(100, startScale * Math.min(scaleFactor, 4));
        console.log(targetK);

        const rotateInterp = d3.interpolate(startRotate, targetRotate);
        //const scaleInterp = d3.interpolate(startScale, targetScale);
        const startTransform = d3.zoomTransform(svgRef.current.node());
        const endTransform = d3.zoomIdentity.scale(targetK);

        const zoomInterp = d3.interpolate(startTransform, endTransform);

        const startK = d3.zoomTransform(svgRef.current.node()).k;
        const kInterp = d3.interpolate(startK, targetK);

        setActiveTerritory(state);
        d3.transition()
            .duration(1250)
            .tween("rotate", () => {
                //const r = d3.interpolate(proj.rotate(), targetRotate);
                return t => {
                    rotateRef.current = rotateInterp(t);
                    proj.rotate(rotateInterp(t));
                    pathRef.current = d3.geoPath().projection(proj);
                    countriesRef.current.selectAll('path').attr('d', pathRef.current);
                    //globeRef.current.attr('r', proj.scale());

                    //svgRef.current.call(zoomRef.current.transform, d3.zoomIdentity.scale(targetK));
                    svgRef.current.call(zoomRef.current.transform, d3.zoomIdentity.scale(kInterp(t)));
                }
            })
            /*.call(
                zoomRef.current.transform,
                d3.zoomIdentity.scale(targetK)
            );
        console.log(zoomRef.current);
        console.log(d3.zoomIdentity);*/
            /*.tween("rotate-zoom", () => t => {
                proj
                    .rotate(rotateInterp(t))
                    //.scale(scaleInterp(t));

                //console.log(proj.scale());
                pathRef.current = d3.geoPath().projection(proj);
                countriesRef.current.selectAll('path').attr('d', pathRef.current);
                globeRef.current.attr('r', proj.scale());
            });*/

        /*const transition = d3.transition()
            .duration(1250)
            .ease(d3.easeCubicInOut);

        proj.fitExtent(
            [[20, 20], [width - 20, height - 20]],
            geom
        );*/

        /*pathRef.current = d3.geoPath().projection(proj);
        countriesRef.current.transition(transition).selectAll('path').attr('d', pathRef.current);*/

        /*const dur = 800;
        const t0 = Date.now();
        const interpRotate = d3.interpolateArray(startRotate, targetRotate);
        const interpScale = d3.interpolateNumber(startScale, targetScale);
        const interpTx = d3.interpolateNumber(startTranslate[0], targetTranslate[0]);
        const interpTy = d3.interpolateNumber(startTranslate[1], targetTranslate[1]);

        const timer = d3.timer(() => {
            const t = Math.min(1, (Date.now() - t0) / dur);
            const e = d3.easeCubicOut(t);
            const r = interpRotate(e);
            proj.rotate(r);
            proj.scale(interpScale(e));
            if (proj.translate) proj.translate([interpTx(e), interpTy(e)]);
            pathRef.current = d3.geoPath().projection(proj);
            countriesRef.current.selectAll('path').attr('d', pathRef.current);
            svgRef.current.select('circle').attr('r', proj.scale());
            if (t === 1) {
                timer.stop();
                if (showPanel) {
                    setPanelData({ id: cultureId, name: state.name, countryName: state.countryName });
                    setPanelVisible(true);
                    pushCountryOnMapUrl(cultureId);
                }
            }
        });*/
    }

    // helper to push/replace URL when a culture is selected / panel shown
    function pushCountryOnMapUrl(cultureId) {
        const aspectSegment = currentAspect ? `/${currentAspect}` : '';
        const url = `/explore/country/${cultureId}/on/map${aspectSegment}`;
        Inertia.get(url, {}, { preserveState: true, preserveScroll: true });
    }

    function revertMapUrl() {
        const url = currentAspect ? `/explore/map/${currentAspect}` : '/explore/map';
        Inertia.get(url, {}, { preserveState: true, preserveScroll: true });
    }

    // quick lookup of groups by family id (not currently used but left for future use)

    // Build a memoized CSS string for groups (React-driven, no direct DOM writes)
    const groupStyles = React.useMemo(() => {
        if (!groups || groups.length === 0) return '';

        var defaultColor = '#EBF3F9';
        return groups.map(group => {
            var groupColor = pSBC(0.666, `#${group.color}`, defaultColor);
            var activeGroupStyle = `.active-g${group.id} .g${group.id} { fill: ${groupColor}; }`;
            var subGroupColor = pSBC(0.333, `#${group.color}`, defaultColor);
            var activeSubGroupStyle = group.subGroups.map(subgGroup => `.active-sg${subgGroup.id} .g${group.id}.sg${subgGroup.id}`).join(', ') + ` { fill: ${subGroupColor}; }`;
            var activeTerritoryStyle = `.active-g${group.id} .g${group.id}:hover { fill: #${group.color} }`;

            // https://stackoverflow.com/questions/3942878/how-to-decide-font-color-in-white-or-black-depending-on-background-color
            var red = parseInt(group.color.substring(0, 2), 16);
            var green = parseInt(group.color.substring(2, 4), 16);
            var blue = parseInt(group.color.substring(4, 6), 16);
            var textColor = (red * 0.299 + green * 0.587 + blue * 0.114) > 186 ? '#000000' : '#ffffff';
            var tooltipStyle = `.tooltip.g${group.id} .state-name .territory-name { background-color: #${group.color}; color: ${textColor}; } .tooltip.g${group.id} .state-name .country-name { background-color: #${group.color}7F; color: ${textColor}; } .tooltip.g${group.id} .arrow { border-bottom-color: #${group.color}; } .tooltip.g${group.id} .details { border-color: #${group.color}; }`;

            return `${activeGroupStyle} ${activeSubGroupStyle} ${activeTerritoryStyle} ${tooltipStyle}`;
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

    // Build SVG stripe patterns for multiGroups and a small stylesheet mapping .multi-{key} to the pattern
    const { multiPatterns, multiPatternStyle } = React.useMemo(() => {
        if (!multiGroups || multiGroups.length === 0) return { multiPatterns: [], multiPatternStyle: '' };

        // map group id -> group for color lookup
        const groupMap = new Map((groups || []).map(g => [g.id, g]));
        const defaultColor = '#EBF3F9';
        const patterns = new Map();
        const styleLines = [];

        multiGroups.forEach(multiGroup => {
            const subGroupsByGroup = Object.groupBy(multiGroup, subGroupId => subGroupToFamily.get(subGroupId)?.id);
            const groupIds = Object.keys(subGroupsByGroup).map(Number).filter(Boolean).sort();

            const baseSelector = multiGroup.map(subGroupId => `.sg${subGroupId}`).join('');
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
                styleLines.push(`${selector} ${baseSelector} { fill: url(#mg-${patternName}); }`);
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
            styleLines.push(`${groupIds.map(groupId => `.active-g${groupId}`).join('')} ${groupIds.map(groupId => `.g${groupId}`).join('')}:hover { fill: url(#mg-${key}); }`);
        });

        return { multiPatterns: [...patterns.values()], multiPatternStyle: styleLines.join('\n') };
    }, [multiGroups, groups, subGroupToFamily]);

    // quick lookup set of multi keys for class assignment (unused currently)

    // ...existing code...

    // Load geojson files directly from public storage: first low resolution, then replace with medium
    async function loadResolutions() {
        if (loading) return;
        setLoading(true);

        const base = '/storage/geojson/';
        const lowUrl = base + 'territories-low.geojson';
        const mediumUrl = base + 'territories-medium.geojson';

        const parseCollection = (json) => {
            const features = (json && json.features) || [];
            return features.map(f => {
                const id = f.properties?.id ?? null;
                const meta = culturesMap.get(id) || {};
                return {
                    id: id,
                    slug: meta.slug || null,
                    name: f.properties?.name || meta.name || null,
                    countryName: f.properties?.countryName || meta.countryName || null,
                    geometry: { land: f.geometry },
                };
            }).filter(s => s.id !== null);
        };

        try {
            // load low resolution first
            const resLow = await fetch(lowUrl, { credentials: 'same-origin' });
            if (resLow.ok) {
                const jsonLow = await resLow.json();
                const lowStates = parseCollection(jsonLow);
                setStates(prev => {
                    const map = new Map(prev.map(s => [s.id, s]));
                    lowStates.forEach(s => map.set(s.id, s));
                    return Array.from(map.values());
                });
            }

            // then load medium resolution and replace geometries when present
            const resMed = await fetch(mediumUrl, { credentials: 'same-origin' });
            if (resMed.ok) {
                const jsonMed = await resMed.json();
                const medStates = parseCollection(jsonMed);
                setStates(prev => {
                    const map = new Map(prev.map(s => [s.id, s]));
                    medStates.forEach(s => {
                        const existing = map.get(s.id) || {};
                        // replace geometry and also overwrite name/countryName if present in medium
                        const merged = Object.assign({}, existing, s, { geometry: s.geometry });
                        map.set(s.id, merged);
                    });
                    return Array.from(map.values());
                });
            }
            /*} catch (e) {
                console.error('Failed to load geojson resolutions', e);*/
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        // Load low then medium resolution files on mount
        loadResolutions();
    }, []);

    // aspect prop from server; keep local state so the select updates instantly while Inertia visit runs
    const [currentAspect, setCurrentAspect] = React.useState(aspect || '');

    // sync whenever the server-provided aspect changes (Inertia visit may update props)
    React.useEffect(() => setCurrentAspect(aspect || ''), [aspect]);

    function handleAspectChange(event) {
        const next = event.target.value || '';
        setCurrentAspect(next);
        const url = next ? `/explore/map/${next}` : '/explore/map';
        // Use Inertia to visit the new URL without full page reload and preserve component state
        Inertia.get(url, {}, { preserveState: true, preserveScroll: true });
    }

    // Initialize SVG, projection, groups and handlers once
    useEffect(() => {
        if (!mapRef.current) return;

        // Clear container just in case, but do not recreate on subsequent state updates
        d3.select(mapRef.current).selectAll('*').remove();

        const width = d3.select("body").node().getBoundingClientRect().width;
        const height = d3.select("body").node().getBoundingClientRect().height;

        const zoom = d3.zoom()
            .scaleExtent([1, maxScaleFactor])
            .on('start', () => { hideTooltip(); if (panelVisibleRef.current) { setPanelVisible(false); revertMapUrl(); } })
            .on('zoom', (event) => {
                /*scaleRef.current = event.transform.k;
                render();*/
                if(event.transform.k > 0.3) {
                    console.log('k = ', event.transform.k);
                    projectionRef.current.scale(initialScale * event.transform.k).rotate(rotateRef.current);
                    pathRef.current = d3.geoPath().projection(projectionRef.current);
                    countriesRef.current.selectAll('path').attr('d', pathRef.current);
                    globeRef.current.attr('r', projectionRef.current.scale());
                    console.log(projectionRef.current.scale());
                } else {
                    event.transform.k = 0.3;
                }
            });

        /*const drag = d3.drag()
            .on("start", (event) => {
                dragStart = [event.x, event.y];
                startRotation = currentRotation.slice();
            })
            .on("drag", (event) => {
                const dx = event.x - dragStart[0];
                const dy = event.y - dragStart[1];

                const sensitivity = 0.25; // tweak this

                currentRotation = [
                    startRotation[0] + dx * sensitivity,
                    startRotation[1] - dy * sensitivity,
                    0
                ];

                render();
            });*/


        const svg = d3.select(mapRef.current)
            .append("svg")
            .attr("width", width)
            .attr("height", height);

        svgRef.current = svg;
        // enable touch-action none so pointer gestures (pinch) reach d3.zoom
        //svg.style('touch-action', 'none');

        const projection = d3.geoOrthographic()
            .scale(initialScale)
            .center([0, 0])
            .rotate([0,-30])
            .translate([width / 2, height / 2]);

        projectionRef.current = projection;
        pathRef.current = d3.geoPath().projection(projection);

        rotateRef.current = projection.rotate();

        // svg defs: radial gradient + subtle drop shadow for spherical look
        const defs = svg.append('defs');
        const radial = defs.append('radialGradient').attr('id', 'globeGradient').attr('cx', '35%').attr('cy', '30%').attr('r', '75%');
        radial.append('stop').attr('offset', '0%').attr('stop-color', '#ffffff').attr('stop-opacity', 0.95);
        radial.append('stop').attr('offset', '55%').attr('stop-color', '#f4f7f9').attr('stop-opacity', 0.95);
        radial.append('stop').attr('offset', '100%').attr('stop-color', '#cfdde6').attr('stop-opacity', 1);

        //const filter = defs.append('filter').attr('id', 'globeDrop').attr('x', '-50%').attr('y', '-50%').attr('width', '200%').attr('height', '200%');
        //filter.append('feDropShadow').attr('dx', 0).attr('dy', 12).attr('stdDeviation', 14).attr('flood-color', '#000').attr('flood-opacity', 0.22);

        // globe for background with gradient + drop shadow
        globeRef.current = svg.append('circle')
            .attr('fill', '#FFFFFF')//'url(#globeGradient)')
            .attr('stroke', 'none')
            .attr('cx', width / 2)
            .attr('cy', height / 2)
            .attr('r', initialScale);

        // groups
        svg.append("g");
        countriesRef.current = svg.append("g").attr("class", "countries");

        const sensitivity = 75;

        // drag to rotate; hide tooltip on interaction start
        svg.call(/*drag*/d3.drag()
            .on('start', () => { hideTooltip(); if (panelVisibleRef.current) { setPanelVisible(false); revertMapUrl(); } })
            .on('drag', (event) => {
                const rotate = projectionRef.current.rotate();
                const k = sensitivity / projectionRef.current.scale();
                projectionRef.current.rotate([
                    rotate[0] + event.dx * k,
                    rotate[1] - event.dy * k
                ]);
                pathRef.current = d3.geoPath().projection(projectionRef.current);
                // update existing paths
                countriesRef.current.selectAll('path').attr('d', pathRef.current);
                globeRef.current.attr('r', projectionRef.current.scale());
            }))
            .call(zoom);

        // cleanup on unmount
        return () => {
            d3.select(mapRef.current).selectAll('*').remove();
            svgRef.current = null;
            countriesRef.current = null;
            projectionRef.current = null;
            pathRef.current = null;
            globeRef.current = null;
            hideTooltip();
            if (tooltipTimeoutRef.current) {
                clearTimeout(tooltipTimeoutRef.current);
                tooltipTimeoutRef.current = null;
            }
        };
    }, []);

    // Hide tooltip when clicking/tapping outside the map. Clicking on a path stops propagation so won't hide.
    useEffect(() => {
        function onDocClick(e) {
            if (!mapRef.current) return;
            if (!mapRef.current.contains(e.target)) {
                hideTooltip();
            }
        }

        document.addEventListener('click', onDocClick);
        return () => document.removeEventListener('click', onDocClick);
    }, []);

    // Incrementally render new states when `states` changes
    useEffect(() => {
        if (!countriesRef.current || !pathRef.current) return;
        if (!states || states.length === 0) return;

        const geoFeatures = states.filter(territory => territory.geometry && territory.geometry.land).map(culture => ({
            type: 'Feature',
            geometry: turf.rewind(culture.geometry.land, { reverse: true }),
            properties: culture,
        }));

        // key by culture id to preserve existing elements and only enter new ones
        const selection = countriesRef.current.selectAll('path').data(geoFeatures, d => d.properties.id);

        // ENTER
        selection.join(
            enter => enter.append('path')
                .attr('class', data => {
                    const id = data.properties.id;
                    const culture = culturesMapRef.current.get(id);
                    if (!culture) {
                        return 'territory';
                    }

                    const subGroupIds = culture.subGroups;
                    const groupIds = (Array.isArray(culture.groups) && culture.groups.length) ? culture.groups : (subGroupIds.map(id => subGroupToFamily.get(id)).filter(Boolean).map(group => group.id));

                    const groupClasses = groupIds.map(groupId => 'g' + groupId).join(' ');
                    const subGroupClasses = subGroupIds.map(subGroupId => 'sg' + subGroupId).join(' ');
                    return `territory ${groupClasses} ${subGroupClasses}`;
                })
                .attr('d', pathRef.current)
                .style('opacity', 1)
                .on('mouseover', function(event, data) {
                    const id = data.properties.id;
                    const culture = culturesMapRef.current.get(id);
                    if (culture) {
                        const subGroupIds = culture.subGroups;
                        const groupIds = (Array.isArray(culture.groups) && culture.groups.length) ? culture.groups : (subGroupIds.map(id => subGroupToFamily.get(id)).filter(Boolean).map(group => group.id));

                        setActiveGroups(groupIds);
                        setActiveSubGroups(subGroupIds);
                    }

                    // merge: let culture metadata override any stale geometry-derived properties
                    setActiveTerritory(Object.assign({}, data.properties || {}, culture));
                    showTooltipAt(event);
                })
                .on('click', function(event, data) {
                    const id = data.properties.id;
                    flyToCulture(id, true);
                    event.stopPropagation();
                })
                .on('mousemove', function(event) {
                    moveTooltipTo(event);
                })
                .on('mouseout', function() {
                    hideTooltip();
                })
            /*.on('click', function(event, d) {
                // open tooltip on tap/click for mobile
                // prevent default to avoid synthetic mouse events and stop propagation so document handler won't hide it
                if (event.preventDefault) event.preventDefault();
                event.stopPropagation();
                setActiveFamily(d.properties.families && d.properties.families[0] ? d.properties.families[0].slug : null);
                setActiveCulture(d.properties || null);
                showTooltipAt(event);
            })*/
            ,
            // UPDATE
            update => update.attr('d', pathRef.current).attr('class', data => {
                    const id = data.properties.id;
                    const culture = culturesMapRef.current.get(id);
                    if (!culture) {
                        return 'territory';
                    }

                    const subGroupIds = culture.subGroups;
                    const groupIds = (Array.isArray(culture.groups) && culture.groups.length) ? culture.groups : (subGroupIds.map(id => subGroupToFamily.get(id)).filter(Boolean).map(group => group.id));

                    const groupClasses = groupIds.map(groupId => 'g' + groupId).join(' ');
                    const subGroupClasses = subGroupIds.map(subGroupId => 'sg' + subGroupId).join(' ');
                    return `territory ${groupClasses} ${subGroupClasses}`;
                }
            ),
            // EXIT
            exit => exit.remove()
        );

    }, [states, aspect, groups, multiGroups, culturesMap]);

    // before return, compute tooltip families derived from activeTerritory
    const tooltipFamilies = new Set(activeTerritory ? (Array.isArray(activeTerritory.groups) && activeTerritory.groups.length ? activeTerritory.groups : (activeTerritory.subGroups || []).map(g =>  subGroupToFamily.get(g)).filter(Boolean)) : []);

    const geoDataForGlobe = React.useMemo(() => [...states.map(state => { return { type: 'Feature', id: state.id, name: state.name, geometry: turf.rewind(state.geometry.land, { reverse: true }) };}).values()], [states]);

    return (
        <>
            <Head>
                <link
                    href="https://fonts.googleapis.com/css2?family=Caudex&family=Cormorant+Garamond:wght@700&family=Open+Sans:wght@700&family=Questrial&display=swap"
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
            <div
                className={`${activeGroups.map(groupId => `active-g${groupId}`).join(' ')} ${activeSubGroups.map(subGroupId => `active-sg${subGroupId}`).join(' ')}`}
                ref={mapRef}></div>
            <div className="title">
                <h1>Explore<br/><em>Altera</em></h1>
                {/* aspect switcher combobox */}
                <div className="aspect-switcher">
                    <label htmlFor="aspect-select">by </label>
                    <select id="aspect-select" aria-label="Map view" value={currentAspect} onChange={handleAspectChange}>
                        <option value="">Map</option>
                        <option value="regions">Regions</option>
                        <option value="languages">Languages</option>
                    </select>
                </div>
                {/* culture selector */}
                <div style={{marginTop: '8px'}}>
                    <label htmlFor="culture-select">Look for a territory</label>
                    <select id="culture-select" onChange={e => { const id = Number(e.target.value); if (id) flyToCulture(id, true); }} value="">
                        <option value="">-- select culture --</option>
                        {states.map(s => (
                            <option key={s.id} value={s.id}>{s.name || s.slug || `#${s.id}`}</option>
                        ))}
                    </select>
                </div>
            </div>
            {/* single tooltip div used for all territories; content rendered by React from activeTerritory */}
            <div ref={tooltipRef} role="tooltip" aria-hidden="true"
                 className={`tooltip ${activeGroups?.length === 1 ? 'g' + activeGroups[0] : ''}`}
                 style={{position: 'absolute', zIndex: 1001, pointerEvents: 'none'}}>
                {activeTerritory ? (
                    <>
                        <div className="arrow"></div>
                        <div className="state-name">
                            <div className="territory-name">{activeTerritory.name}</div>
                            {activeTerritory.countryName ?
                                <div className="country-name">{activeTerritory.countryName}</div> : null}
                        </div>
                        {activeTerritory.languoid?.name ? (
                            <div className="details">
                                <div className="language-name">{activeTerritory.languoid?.name}</div>
                                <div className="language-code">{activeTerritory.languoid?.code}</div>
                                <div className="footer">
                                    <div
                                        className="language-family-name">{([...tooltipFamilies.values()] || []).map(f => f.name).sort().join(', ')}</div>
                                    <div className="script-name">{activeTerritory.script}</div>
                                </div>
                            </div>
                        ) : null}
                    </>
                ) : null}
            </div>
            {/* sliding panel */}
            <div className={`detail-panel ${panelVisible ? 'visible' : ''}`} style={{position: 'fixed', left: 0, right: 0, bottom: 0, height: '66.666vh', transform: panelVisible ? 'translateY(0)' : 'translateY(100%)', transition: 'transform 400ms ease', zIndex: 2000, background: '#fff', boxShadow: '0 -8px 20px rgba(0,0,0,0.2)'}}>
                <div style={{padding: '1em'}}>
                    {panelData ? (
                        <div>
                            <h2>{panelData.name}</h2>
                            <p>{panelData.countryName}</p>
                        </div>
                    ) : (<div style={{padding: '1em'}}>Loading...</div>)}
                </div>
            </div>
            <Globe></Globe>
        </>
    );
}
