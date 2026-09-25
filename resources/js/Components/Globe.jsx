import React, {useEffect, useMemo, useRef, useState} from "react";
import * as d3 from "d3";
import Tooltip from "@/Components/Tooltip";
import {Inertia} from "@inertiajs/inertia";
import Almanach from "@/Components/Almanach";
import {getBaseScale} from "@/lib/geo/viewport";
import {fitRotationAndScale} from "@/lib/geo/fitFeature";
import {getGroupIds, highlightClasses, stripActiveClasses} from "@/lib/map/classNames";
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
import {useTooltipController} from "@/hooks/useTooltipController";
import {useLatestRef} from "@/hooks/useLatestRef";
import {createCamera} from "@/lib/globe/Camera";
import {createGlobeScene} from "@/lib/globe/GlobeScene";

/** Length of the focus and expand animations, in milliseconds. */
const ANIMATION_DURATION = 1250;

/** How far the globe can be zoomed in, as a multiple of its resting size. */
const MAX_SCALE = 10;

/** Container height when the detail panel is open, and when it is not, in vh. */
const PANEL_OPEN_HEIGHT = 34;
const PANEL_CLOSED_HEIGHT = 100;

export default function Globe({ aspect, cultures, groups, country }) {
    const [currentAspect, setCurrentAspect] = useState(aspect || '');
    // sync whenever the server-provided aspect changes (Inertia visit may update props)
    useEffect(() => setCurrentAspect(aspect), [aspect]);

    const [currentCountrySlug, setCurrentCountrySlug] = useState(country?.slug || '');
    useEffect(() => setCurrentCountrySlug(country?.slug || ''), [country]);

    const previousCountrySlugRef = useRef(null);
    const hasDataRef = useRef(false);

    const {territories, bounds} = useTerritories();
    const [hoveredId, setHoveredId] = useState(null);
    const [showAllGroups, setShowAllGroups] = useState(false);

    const containerRef = useRef();
    const svgRef = useRef();
    const tooltipRef = useRef();

    const tooltip = useTooltipController(tooltipRef);

    const territoriesById = useMemo(() => buildTerritoriesById(territories), [territories]);
    const culturesById = useMemo(() => buildCulturesById(cultures), [cultures]);
    const groupsById = useMemo(() => buildGroupsById(groups), [groups]);
    const groupIdsBySubGroupId = useMemo(() => buildGroupIdsBySubGroupId(groups), [groups]);
    const territoriesBySlug = useMemo(() => buildTerritoriesBySlug(territories), [territories]);

    const hoveredTerritory = useMemo(() => territoriesById.get(hoveredId)?.properties, [hoveredId, territoriesById]);
    const hoveredCulture = useMemo(() => culturesById.get(hoveredId), [hoveredId, culturesById]);
    const hoveredGroups = useMemo(() => getGroupIds(hoveredCulture, groupIdsBySubGroupId).map(groupId => groupsById.get(groupId)), [hoveredCulture, groupsById, groupIdsBySubGroupId]);
    const hoveredSubGroups = useMemo(() => hoveredCulture?.subGroups.flatMap(subGroupId => groupsById.get(groupIdsBySubGroupId.get(subGroupId)).subGroups.filter(subGroup => subGroup.id === subGroupId)) ?? [], [hoveredCulture, groupsById, groupIdsBySubGroupId]);

    const countries = useMemo(() => buildCountryList(territories), [territories]);

    // Camera state deliberately lives outside React; see lib/globe/Camera.
    const cameraRef = useRef(null);
    if (cameraRef.current === null) {
        cameraRef.current = createCamera({maxScale: MAX_SCALE});
    }
    const camera = cameraRef.current;

    const sceneRef = useRef(null);

    // The panel height animates independently of the camera: dragging the globe
    // stops the camera, but the panel must still finish opening or closing.
    const heightAnimationRef = useRef(null);

    function isPanelAnimating() {
        return heightAnimationRef.current !== null;
    }

    function getViewport() {
        return {
            width: containerRef.current.clientWidth,
            height: containerRef.current.clientHeight
        };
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
            // globe has to be redrawn. When the camera is animating too it is
            // already redrawing every frame, and a second call would just draw
            // all 1500-odd paths twice.
            if (!camera.isAnimating()) {
                sceneRef.current?.render();
            }

            heightAnimationRef.current = t < 1 ? requestAnimationFrame(step) : null;
        }

        heightAnimationRef.current = requestAnimationFrame(step);
    }

    function expand() {
        animateContainerHeight(country ? PANEL_OPEN_HEIGHT : PANEL_CLOSED_HEIGHT, PANEL_CLOSED_HEIGHT);
    }

    function focusCountry(feature) {
        const heightInVh = country ? PANEL_OPEN_HEIGHT : PANEL_CLOSED_HEIGHT;

        // Fit against the height the container will END at, not the one it has
        // now, or the country lands at the wrong zoom once the panel has
        // finished opening.
        const {width, height} = getViewport();
        const targetHeight = height / heightInVh * PANEL_OPEN_HEIGHT;

        const {rotation, scale} = fitRotationAndScale(feature, {
            width,
            height: targetHeight,
            baseScale: getBaseScale(),
            maxScale: MAX_SCALE
        });

        camera.tweenTo({rotation, scale, duration: ANIMATION_DURATION});
        animateContainerHeight(heightInVh, PANEL_OPEN_HEIGHT);
    }

    function focusCountryImmediately(feature) {
        const {width, height} = getViewport();

        camera.setView(fitRotationAndScale(feature, {
            width,
            height,
            baseScale: getBaseScale(),
            maxScale: MAX_SCALE
        }));
    }

    // Pointer handlers. The scene reads these through a ref at call time, so
    // they see current props without anything being mirrored into refs.

    function handleHover(event, feature) {
        const id = feature.properties.id;
        const culture = culturesById.get(id);

        if (culture) {
            containerRef.current.className =
                stripActiveClasses(containerRef.current.className)
                + ' ' + highlightClasses(culture, groupIdsBySubGroupId);
        }

        setHoveredId(id);
        tooltip.showAt(event);
    }

    function handleLeave() {
        tooltip.hide();
        containerRef.current.className = stripActiveClasses(containerRef.current.className);
        setHoveredId(null);
    }

    function handleSelect(event, feature) {
        event.stopPropagation();
        selectCountry(feature.properties.slug);
    }

    const handlersRef = useLatestRef({
        onHover: handleHover,
        onMove: event => tooltip.follow(event),
        onLeave: handleLeave,
        onSelect: handleSelect
    });

    // Build the scene once, and keep it for the life of the component.
    useEffect(() => {
        const scene = createGlobeScene({
            svgElement: svgRef.current,
            getViewport,
            camera,
            maxScale: MAX_SCALE,
            getHandlers: () => handlersRef.current
        });

        sceneRef.current = scene;

        camera.attachTo(d3.select(svgRef.current), {onChange: scene.render, getViewport});

        const resizeObserver = new ResizeObserver(() => {
            if (!camera.isAnimating() && !isPanelAnimating()) {
                scene.render();
            }
        });
        resizeObserver.observe(containerRef.current);

        return () => {
            resizeObserver.disconnect();
            camera.stop();
            scene.destroy();
            sceneRef.current = null;
        };
    }, []);

    // Feed the scene, then move the camera if the selection changed.
    useEffect(() => {
        const scene = sceneRef.current;
        if (!scene || !territories) return;

        scene.setData({territories, bounds, culturesById, groupIdsBySubGroupId, currentSlug: currentCountrySlug});

        // The first geometry to arrive is placed, never animated to: opening
        // straight onto a country should start there rather than fly there.
        if (!hasDataRef.current) {
            hasDataRef.current = true;

            if (currentCountrySlug) {
                focusCountryImmediately(territoriesBySlug.get(currentCountrySlug));
            }

            previousCountrySlugRef.current = currentCountrySlug || null;
            scene.render();
            return;
        }

        scene.render();

        if (currentCountrySlug) {
            if (currentCountrySlug !== previousCountrySlugRef.current) {
                focusCountry(territoriesBySlug.get(currentCountrySlug));
                previousCountrySlugRef.current = currentCountrySlug;
            }
        } else if (previousCountrySlugRef.current !== null) {
            expand();
            previousCountrySlugRef.current = null;
        }
    }, [territories, bounds, culturesById, groupIdsBySubGroupId, currentCountrySlug]);

    function handleAspectChange(event) {
        const next = event.target.value || '';
        setCurrentAspect(next);
        const url = currentCountrySlug ? countryUrl(currentCountrySlug, next) : globeUrl(next);

        // Use Inertia to visit the new URL without full page reload and preserve component state
        Inertia.get(url, {}, { preserveState: true, preserveScroll: true });
    }

    function selectCountry(slug) {
        containerRef.current.style.height = currentCountrySlug ? `${PANEL_OPEN_HEIGHT}vh` : `${PANEL_CLOSED_HEIGHT}vh`;
        setCurrentCountrySlug(slug);
        Inertia.get(getCountryUrl(slug), {}, { preserveState: true, preserveScroll: true, only: ["country"] });
    }

    function getCountryUrl(slug) {
        return countryUrl(slug, currentAspect);
    }

    // React handler for dropdown
    function handleSelectFromDropdown(e) {
        selectCountry(e.target.value);
    }

    function handleExpand(event) {
        containerRef.current.style.height = `${PANEL_OPEN_HEIGHT}vh`;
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
                </div>
                <div className="territory-lookup">
                    <label htmlFor={"territory-select"}>Look for a territory</label>
                    <div className={"territory-switcher"}>
                        <select
                            id={"territory-select"}
                            onChange={handleSelectFromDropdown}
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
