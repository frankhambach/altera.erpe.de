import React, {useEffect, useMemo, useRef, useState} from "react";
import * as d3 from "d3";
import Tooltip from "@/Components/Tooltip";
import {Inertia} from "@inertiajs/inertia";
import Almanach from "@/Components/Almanach";
import {dot, lonLatToVector} from "@/lib/geo/vector";
import {getBaseScale} from "@/lib/geo/viewport";
import {fitRotationAndScale} from "@/lib/geo/fitFeature";
import {
    getGroupIds,
    highlightClasses,
    labelClasses,
    stripActiveClasses,
    territoryClasses
} from "@/lib/map/classNames";
import {countryUrl, globeUrl} from "@/lib/map/urls";
import {
    buildCountryList,
    buildCulturesById,
    buildGroupIdsBySubGroupId,
    buildGroupsById,
    buildTerritoriesById,
    buildTerritoriesBySlug
} from "@/lib/map/lookups";
import {useTerritories} from "@/hooks/useTerritories";
import {createCamera} from "@/lib/globe/Camera";

/** Length of the focus and expand animations, in milliseconds. */
const ANIMATION_DURATION = 1250;

export default function Globe({ aspect, cultures, groups, country }) {
    const [currentAspect, setCurrentAspect] = useState(aspect || '');
    // sync whenever the server-provided aspect changes (Inertia visit may update props)
    useEffect(() => setCurrentAspect(aspect), [aspect]);
    const currentAspectRef = useRef(currentAspect);
    useEffect(() => { currentAspectRef.current = currentAspect; }, [currentAspect]);

    const [currentCountrySlug, setCurrentCountrySlug] = useState(country?.slug || '');
    useEffect(() => setCurrentCountrySlug(country?.slug || ''), [country]);

    const currentCountrySlugRef = useRef(currentCountrySlug);
    useEffect(() => {
        currentCountrySlugRef.current = currentCountrySlug;
    }, [currentCountrySlug]);

    const previousCountrySlugRef = useRef('');

    const {territories} = useTerritories();
    const [hoveredId, setHoveredId] = useState(null);
    const [showAllGroups, setShowAllGroups] = useState(false);

    const containerRef = useRef();
    const svgRef = useRef();
    const tooltipRef = useRef();

    const maxScale = 10;

    // Camera state deliberately lives outside React; see lib/globe/Camera.
    // Created once, so it survives the render effect re-running.
    const cameraRef = useRef(null);
    if (cameraRef.current === null) {
        cameraRef.current = createCamera({maxScale});
    }
    const camera = cameraRef.current;

    // Panel height animates independently of the camera: dragging the globe
    // stops the camera, but the panel must still finish opening or closing.
    const heightAnimationRef = useRef(null);

    const territoriesById = useMemo(() => buildTerritoriesById(territories), [territories]);
    const culturesById = useMemo(() => buildCulturesById(cultures), [cultures]);
    const groupsById = useMemo(() => buildGroupsById(groups), [groups]);
    const groupIdsBySubGroupId = useMemo(() => buildGroupIdsBySubGroupId(groups), [groups]);

    const territoriesBySlug = useMemo(() => buildTerritoriesBySlug(territories), [territories]);

    const culturesByIdRef = useRef(culturesById);
    useEffect(() => { culturesByIdRef.current = culturesById; }, [culturesById]);
    const groupIdsBySubGroupIdRef = useRef(groupIdsBySubGroupId);
    useEffect(() => { groupIdsBySubGroupIdRef.current = groupIdsBySubGroupId; }, [groupIdsBySubGroupId]);

    const hoveredTerritory = useMemo(() => territoriesById.get(hoveredId)?.properties, [hoveredId, territoriesById]);
    const hoveredCulture = useMemo(() => culturesById.get(hoveredId), [hoveredId, culturesById]);
    const hoveredGroups = useMemo(() => getGroupIds(hoveredCulture, groupIdsBySubGroupId).map(groupId => groupsById.get(groupId)), [hoveredCulture, groupsById, groupIdsBySubGroupId]);
    const hoveredSubGroups = useMemo(() => hoveredCulture?.subGroups.flatMap(subGroupId => groupsById.get(groupIdsBySubGroupId.get(subGroupId)).subGroups.filter(subGroup => subGroup.id === subGroupId)) ?? [], [hoveredCulture, groupsById, groupIdsBySubGroupId]);

    // build country list once
    const countries = useMemo(() => buildCountryList(territories), [territories]);

    useEffect(() => {
        if (!territories) return;

        const svg = d3.select(svgRef.current);
        //svg.selectAll("*").remove();

        function getInitialProjection() {
            const width = containerRef.current.clientWidth;
            const height = containerRef.current.clientHeight;
            return d3.geoOrthographic()
                .translate([width / 2, height / 2])
                .scale(getBaseScale())
                .rotate([0,-30])
                .clipAngle(90);
        }

        const projection = getInitialProjection();
        const isInitialRendering = svg.select('path.territory').node() === null;

        const path = d3.geoPath(projection);

        if (!svg.select('.background').node()) {
            svg.append('circle').attr('class', 'background').attr('fill', 'white');
        }

        if (!svg.select('.graticules').node()) {
            const graticuleLayer = svg.append("g").attr('class', 'graticules');
            const graticule = d3.geoGraticule();
            const graticulePath = graticuleLayer.append("path")
                .datum(graticule())
                .attr("fill", "none")
                .attr("stroke", "#999")
                .attr("stroke-opacity", 0.5)
                .attr("stroke-width", 0.5);
        }

        // Listeners are bound once, on enter; classes and geometry are re-applied
        // to the merged enter+update selection that join() returns.
        const classContext = {culturesById, groupIdsBySubGroupId, currentSlug: currentCountrySlug};

        svg.selectAll("path.territory")
            .data(territories, data => data.properties.id)
            .join(enter => enter.append('path')
                .on('mouseover', function(event, data) {
                    const id = data.properties.id;
                    const culture = culturesByIdRef.current?.get(id);
                    if (culture) {
                        containerRef.current.className =
                            stripActiveClasses(containerRef.current.className)
                            + ' ' + highlightClasses(culture, groupIdsBySubGroupIdRef.current);
                    }

                    setHoveredId(id);
                    showTooltipAt(event);
                })
                .on('click', function(event, data) {
                    const slug = data.properties.slug;
                    containerRef.current.style.height = currentCountrySlugRef.current ? '34vh' : '100vh';
                    setCurrentCountrySlug(slug);
                    Inertia.get(countryUrl(slug, currentAspectRef.current), {}, { preserveState: true, preserveScroll: true, only: ["country"] });
                    event.stopPropagation();
                })
                .on('mousemove', function(event) {
                    moveTooltipTo(event);
                })
                .on('mouseout', function() {
                    hideTooltip();
                }))
            .attr('class', data => territoryClasses(data, classContext))
            .attr('d', path);

        /*if (!svg.select('.current-country-overlay').node()) {
            svg.append('use').attr('class', 'current-country-overlay').attr('href', '#current').attr('fill', 'none');
        }*/
        svg.selectAll("path.current-territory")
            .data(territories.filter(territory => territory.properties.slug === currentCountrySlug), data => data.properties.id)
            .join("path")
            .attr('class', 'current-territory');

        // Sort features by area (priority)
        const featuresSorted = [...territories.filter(territory => territory.properties.slug === currentCountrySlug), ...[...territories.filter(territory => territory.properties.slug !== currentCountrySlug)].sort(
            (a, b) => d3.geoArea(b) - d3.geoArea(a)
        )];

        // LABEL INIT
        const labelLayer = svg.select('.labels').node() ? svg.select('.labels') : svg.append('g').attr('class', 'labels');
        labelLayer.selectAll("text")
            .data(featuresSorted, d => d.properties.id)
            .join("text")
            .style("pointer-events", "none")
            //.style("opacity", 0)
            .text(data => data.properties.name)
            .attr('class', data => labelClasses(data, classContext));

        if (!svg.select('.shadow').node()) {
            // svg defs: radial gradient + subtle drop shadow for spherical look
            const defs = svg.append('defs');
            const radial = defs.append('radialGradient').attr('id', 'globeGradient').attr('cx', '35%').attr('cy', '30%').attr('r', '75%');
            radial.append('stop').attr('offset', '0%').attr('stop-color', '#ffffff').attr('stop-opacity', 0);
            //radial.append('stop').attr('offset', '85%').attr('stop-color', '#ffffff').attr('stop-opacity', 0.1);
            radial.append('stop').attr('offset', '100%').attr('stop-color', '#000000').attr('stop-opacity', 0.1);

            //const filter = defs.append('filter').attr('id', 'globeDrop').attr('x', '-50%').attr('y', '-50%').attr('width', '200%').attr('height', '200%');
            //filter.append('feDropShadow').attr('dx', 0).attr('dy', 12).attr('stdDeviation', 14).attr('flood-color', '#000').attr('flood-opacity', 0.22);

            svg.append('circle').attr('class', 'shadow').attr('fill', 'url(#globeGradient)');
        }

        camera.attachTo(svg, {
            onChange: render,
            getViewport: () => ({
                width: containerRef.current.clientWidth,
                height: containerRef.current.clientHeight
            })
        });

        function overlaps(a, b) {
            return !(a.x2 < b.x1 || a.x1 > b.x2 || a.y2 < b.y1 || a.y1 > b.y2);
        }

        function render() {
            const width = containerRef.current.clientWidth;
            const height = containerRef.current.clientHeight;
            const baseScale = getBaseScale();
            //console.log('render');

            //console.log(width, height, scaleRef.current, baseScale * scaleRef.current);
            //console.trace();
            svg.selectAll("circle")
            //background
                .attr("cx", width / 2)
                .attr("cy", height / 2)
                .attr("r", baseScale * camera.scale);

            projection
                .translate([width / 2, height / 2])
                .rotate(camera.rotation)
                .scale(baseScale * camera.scale);

            const viewportRadius =
                Math.sqrt(
                    width * width +
                    height * height
                ) / 2;

            const visibleAngle =
                Math.asin(
                    Math.min(1, viewportRadius / (baseScale * camera.scale))
                );
            const cosVisible = Math.cos(visibleAngle);
            const sinVisible = Math.sin(visibleAngle);

            const viewCenterLonLat =
                projection.invert([width / 2, height / 2]);

            const viewVector =
                lonLatToVector(viewCenterLonLat);

            svg.selectAll("path").attr("d", data => {
                const bounds = data._bounds;
                if (bounds) {
                    if (bounds && dot(viewVector, bounds.center) < bounds.cosLimit) {
                        //console.log('skipped', data.properties.name, dot(viewVector, bounds.center), bounds.cosLimit);
                        return;
                    }

                    const limit = cosVisible * bounds.cosRadius - sinVisible * bounds.sinRadius;
                    if (dot(viewVector, bounds.center) < limit) {
                        return;
                    }
                }

                return path(data);
            });

            // --- LABELS ---
            const placed = [];

            labelLayer.selectAll("text")
                .each(function(d) {
                    //return null;
                    const el = d3.select(this);

                    const bounds = d._bounds;
                    if (bounds) {
                        if (dot(viewVector, bounds.center) - bounds.cosLimit < 0.25) {
                            el.style("opacity", 0);
                            return;
                        }

                        const limit = cosVisible * bounds.cosRadius - sinVisible * bounds.sinRadius;
                        if (dot(viewVector, bounds.center) < limit) {
                            el.style("opacity", 0);
                            return;
                        }
                    }

                    const centroidGeo = d._bounds.centerLonLat;//d3.geoCentroid(d);

                    /*const visible =
                        d3.geoDistance(centroidGeo, [
                            -rotationRef.current[0],
                            -rotationRef.current[1]
                        ]) < Math.PI / 2.5;

                    if (!visible) {
                        el.style("opacity", 0);
                        return;
                    }*/

                    const [[x0, y0], [x1, y1]] = path.bounds(d);
                    const area = (x1 - x0) * (y1 - y0);

                    const maxCutoffArea = Math.min(height, width);
                    if (area < maxCutoffArea + (maxCutoffArea - camera.scale * maxCutoffArea) / (maxScale - 1)) {
                        el.style("opacity", 0);
                        return;
                    }

                    const fontSize = Math.max(12, Math.min(20, (area * 2 / 5000) + 12));

                    const [x, y] = projection(centroidGeo) || [];
                    if (!x || !y) {
                        el.style("opacity", 0);
                        return;
                    }

                    const labelHeight = fontSize;
                    const labelWidth = el.text().length * fontSize;
                    const labelBoundingBox = {
                        x1: x - labelWidth / 2,
                        x2: x + labelWidth / 2,
                        y1: y - labelHeight / 2,
                        y2: y + labelHeight / 2,
                    };
                    const tooClose = placed.some(p => overlaps(labelBoundingBox, p));
                    // TODO: try again with smaller font

                    if (tooClose) {
                        el.style("opacity", 0);
                        return;
                    }

                    el
                        .attr("x", x)
                        .attr("y", y)
                        .attr("font-size", fontSize)
                        .style("opacity", 1);

                    placed.push(labelBoundingBox);
                });
        }

        let tooltipTimeout = null;
        let tooltipAnimationFrame = null;

        // Draw countries
        function moveTooltip(tooltip, event) {
            if (tooltipAnimationFrame) {
                cancelAnimationFrame(tooltipAnimationFrame);
            }

            tooltipAnimationFrame = requestAnimationFrame(() => {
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
                tooltipAnimationFrame = null;
            });
        }

        function showTooltipAt(event) {
            const tooltip = tooltipRef.current;
            if (!tooltip) {
                return;
            }

            // clear any pending hide timeout
            if (tooltipTimeout) {
                clearTimeout(tooltipTimeout);
                tooltipTimeout = null;
            }

            tooltip.style.visibility = 'visible';
            tooltip.style.opacity = '1';
            tooltip.setAttribute('aria-hidden', 'false');
            //console.log('show tooltip');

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
            if (tooltipTimeout) {
                clearTimeout(tooltipTimeout);
            }

            tooltipTimeout = setTimeout(() => {
                if (tooltip)
                {
                    tooltip.style.visibility = 'hidden';
                }

                tooltipTimeout = null;
            }, 220); // slightly longer than CSS transition

            containerRef.current.className = stripActiveClasses(containerRef.current.className);
            setHoveredId(null);
            if (tooltipAnimationFrame) {
                cancelAnimationFrame(tooltipAnimationFrame);
                tooltipAnimationFrame = null;
            }
        }

        function isPanelAnimating() {
            return heightAnimationRef.current !== null;
        }

        /** Animate the map container between two heights, in vh. */
        function animateContainerHeight(fromVh, toVh) {
            if (heightAnimationRef.current) {
                cancelAnimationFrame(heightAnimationRef.current);
            }

            const interpolateHeight = d3.interpolate(fromVh, toVh);
            const start = performance.now();

            function step(now) {
                // rAF reports the frame's start time, which can predate `start`.
                // Clamping keeps the interpolation from overshooting its range.
                const t = Math.max(0, Math.min(1, (now - start) / ANIMATION_DURATION));

                containerRef.current.style.height = `${interpolateHeight(t)}vh`;

                // Resizing the container moves the projection's centre, so the
                // globe has to be redrawn. When the camera is animating too it
                // is already redrawing every frame, and a second call would
                // just draw all 1500-odd paths twice.
                if (!camera.isAnimating()) {
                    render();
                }

                heightAnimationRef.current = t < 1 ? requestAnimationFrame(step) : null;
            }

            heightAnimationRef.current = requestAnimationFrame(step);
        }

        function expand() {
            animateContainerHeight(country ? 34 : 100, 100);
        }

        // --- Focus logic (shared by click + dropdown) ---
        function focusCountry(feature) {
            const heightInVh = country ? 34 : 100;

            // Fit against the height the container will END at, not the one it
            // has now, or the country lands at the wrong zoom once the panel
            // has finished opening.
            const height = containerRef.current.clientHeight;
            const targetHeight = height / heightInVh * 34;

            const {rotation, scale} = fitRotationAndScale(feature, {
                width: containerRef.current.clientWidth,
                height: targetHeight,
                baseScale: getBaseScale(),
                maxScale
            });

            camera.tweenTo({rotation, scale, duration: ANIMATION_DURATION});
            animateContainerHeight(heightInVh, 34);
        }

        function focusCountryImmediately(feature){
            camera.setView(fitRotationAndScale(feature, {
                width: containerRef.current.clientWidth,
                height: containerRef.current.clientHeight,
                baseScale: getBaseScale(),
                maxScale
            }));
        }

        const resizeObserver = new ResizeObserver(() => {
            if (!camera.isAnimating() && !isPanelAnimating()) {
                render();
            }
        });
        resizeObserver.observe(containerRef.current);

        if (isInitialRendering) {
            // map newly rendered
            if (currentCountrySlug) {
                // initialProjection on country without animation
                focusCountryImmediately(territoriesBySlug.get(currentCountrySlug));
                previousCountrySlugRef.current = currentCountrySlug;
            } else {
                // default initialProjection
            }

            render();
        } else {

            render();

            // map already rendered
            //console.log(currentCountrySlug, previousCountrySlugRef.current);
            if (currentCountrySlug) { // use currentCountrySlug (easier to track in React state) rather than country prop directly, to avoid unnecessary focus if country object reference changes without actual country change)
                if (currentCountrySlug != previousCountrySlugRef.current) {
                    // if country is not the same as previousCountry then focusCountry
                    // previousCountry will be saved in ref
                    //console.log('animating to country ', currentCountrySlug);
                    focusCountry(territoriesBySlug.get(currentCountrySlug));
                    previousCountrySlugRef.current = currentCountrySlug;
                }
            } else {
                if (previousCountrySlugRef.current != null) {
                    expand();
                    previousCountrySlugRef.current = null;
                }
            }
        }

        return () => resizeObserver.disconnect();
    }, [territories, culturesById, groupIdsBySubGroupId, currentCountrySlug]);

    // Hide tooltip when clicking/tapping outside the map. Clicking on a path stops propagation so won't hide.
    /*useEffect(() => {
        function onDocClick(e) {
            if (containerRef.current && !containerRef.current.contains(e.target)) {
                hideTooltip();
            }
        }

        document.addEventListener('click', onDocClick);
        return () => document.removeEventListener('click', onDocClick);
    }, []);*/

    function handleAspectChange(event) {
        const next = event.target.value || '';
        setCurrentAspect(next);
        const url = currentCountrySlug ? countryUrl(currentCountrySlug, next) : globeUrl(next);

        // Use Inertia to visit the new URL without full page reload and preserve component state
        Inertia.get(url, {}, { preserveState: true, preserveScroll: true });
    }

    function selectCountry(slug) {
        containerRef.current.style.height = currentCountrySlug ? '34vh' : '100vh';
        setCurrentCountrySlug(slug);
        Inertia.get(getCountryUrl(slug), {}, { preserveState: true, preserveScroll: true, only: ["country"] });
    }

    function getCountryUrl(slug) {
        return countryUrl(slug, currentAspect);
    }

    // React handler for dropdown
    function handleSelect(e) {
        const slug = e.target.value;
        selectCountry(slug);
    }

    function handleExpand(event) {
        containerRef.current.style.height = `34vh`;
        setCurrentCountrySlug('');
        Inertia.get(globeUrl(currentAspect), {}, { preserveState: true, preserveScroll: true, only: ["country"] });
    }

    function getAspectName(){
        switch (aspect){
            case 'regions':
                return 'Regions';;
            case 'languages':
                return 'Language Families';
            case 'scripts':
                return 'Scripts';
            case 'religions':
                return 'Religions';
            default:
                return 'Federations'
        }
    }

    // height: `${100 - progress * 66}vh`,
    return (
        <div className={currentCountrySlug ? 'territory-details' : 'explore'} style={{width: "100%", height: "100vh", display: "flex", flexDirection: "column"}}>
            <div
                ref={containerRef}
                className={'map' + (showAllGroups ? ' active-g-all' : '')}>
                <div className="title">
                    <h1>Explore<br /><em>Altera</em></h1>
                    {/* aspect switcher combobox */}
                    <div className="aspect-switcher">
                        <label htmlFor="aspect-select">by </label>
                        <select id="aspect-select" aria-label="Map view" value={currentAspect} onChange={handleAspectChange}>
                            <option value="countries">Countries</option>
                            <option value="regions">Regions</option>
                            <option value="languages">Languages</option>
                            <option value="scripts">Scripts</option>
                            {/*<option value="religions">Religions</option>*/}
                        </select>
                    </div>
                    <label className={"show-all-groups-switcher"}>
                        <div className={"switch"}>
                            <input id={"show-all-groups"} type={"checkbox"} value={showAllGroups} onChange={e => setShowAllGroups(e.target.checked)}/>
                            <div className={"slider round"} htmlFor={"show-all-groups"}></div>
                        </div>
                        <div className={"label"} htmlFor={"show-all-groups"}>Show all {getAspectName()}</div>
                    </label>
                    {/* culture selector
                    <div style={{marginTop: '8px'}}>
                        <label htmlFor="culture-select">Look for a territory</label>
                        <select id="culture-select" onChange={e => { const id = Number(e.target.value); if (id) flyToCulture(id, true); }} value="">
                            <option value="">-- select culture --</option>
                            {states.map(s => (
                                <option key={s.id} value={s.id}>{s.name || s.slug || `#${s.id}`}</option>
                            ))}
                        </select>
                    </div>*/}
                </div>
                <div className="territory-lookup">
                    <label htmlFor={"territory-select"}>Look for a territory</label>
                    <div className={"territory-switcher"}>
                        <select
                            id={"territory-select"}
                            onChange={handleSelect}
                            value={currentCountrySlug}
                        >
                            {countries.map(c => (
                                <option key={c.name} value={c.slug}>{c.name}</option>
                            ))}
                        </select>
                    </div>
                </div>

                <svg ref={svgRef} style={{width: "100%", height: "100%"}}/>
            </div>

            <Tooltip ref={tooltipRef} territory={hoveredTerritory} culture={hoveredCulture} aspect={aspect} groups={hoveredGroups} subGroups={hoveredSubGroups}/>
            {country != null ? <div className={"expand"}><button onClick={handleExpand}>Expand</button></div> : null}
            {country != null ? <Almanach country={country} selectCountry={selectCountry} getCountryUrl={getCountryUrl}/> : null}
        </div>
    );
}
