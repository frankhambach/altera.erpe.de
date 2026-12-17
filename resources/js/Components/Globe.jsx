import React, {useEffect, useMemo, useRef, useState} from "react";
import * as d3 from "d3";
import Tooltip from "@/Components/Tooltip";
import {router} from "@inertiajs/react";
import Almanach from "@/Components/Almanach";
import MapControls from "@/Components/MapControls";
import PolityLookup from "@/Components/PolityLookup";
import {getBaseScale} from "@/lib/geo/viewport";
import {fitRotationAndScale} from "@/lib/geo/fitFeature";
import {getGroupIds, highlightClasses} from "@/lib/map/classNames";
import {polityUrl, globeUrl} from "@/lib/map/urls";
import {
    buildPolityList,
    buildPolitiesById,
    buildGroupIdsBySubGroupId,
    buildGroupsById,
    buildFeaturesById,
    buildFeaturesBySlug
} from "@/lib/map/lookups";
import {useFeatures} from "@/hooks/useFeatures";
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

export default function Globe({ dimension, polities, groups, polity }) {
    const [currentDimension, setCurrentDimension] = useState(dimension || '');
    // sync whenever the server-provided dimension changes (Inertia visit may update props)
    useEffect(() => setCurrentDimension(dimension), [dimension]);

    const [currentPolitySlug, setCurrentPolitySlug] = useState(polity?.slug || '');
    useEffect(() => setCurrentPolitySlug(polity?.slug || ''), [polity]);

    const previousPolitySlugRef = useRef(null);
    const hasDataRef = useRef(false);

    const {features, resolutions, requestDetail} = useFeatures();
    const [hoveredId, setHoveredId] = useState(null);
    const [showAllGroups, setShowAllGroups] = useState(false);

    const containerRef = useRef();
    const svgRef = useRef();
    const tooltipRef = useRef();

    const tooltip = useTooltipController(tooltipRef);

    const featuresById = useMemo(() => buildFeaturesById(features), [features]);
    const politiesById = useMemo(() => buildPolitiesById(polities), [polities]);
    const groupsById = useMemo(() => buildGroupsById(groups), [groups]);
    const groupIdsBySubGroupId = useMemo(() => buildGroupIdsBySubGroupId(groups), [groups]);
    const featuresBySlug = useMemo(() => buildFeaturesBySlug(features), [features]);

    const hoveredFeature = useMemo(() => featuresById.get(hoveredId)?.properties, [hoveredId, featuresById]);
    const hoveredPolity = useMemo(() => politiesById.get(hoveredId), [hoveredId, politiesById]);
    const hoveredGroups = useMemo(() => getGroupIds(hoveredPolity, groupIdsBySubGroupId).map(groupId => groupsById.get(groupId)), [hoveredPolity, groupsById, groupIdsBySubGroupId]);
    const hoveredSubGroups = useMemo(() => hoveredPolity?.subGroups.flatMap(subGroupId => groupsById.get(groupIdsBySubGroupId.get(subGroupId)).subGroups.filter(subGroup => subGroup.id === subGroupId)) ?? [], [hoveredPolity, groupsById, groupIdsBySubGroupId]);

    const polityList = useMemo(() => buildPolityList(features), [features]);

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
        animateContainerHeight(polity ? PANEL_OPEN_HEIGHT : PANEL_CLOSED_HEIGHT, PANEL_CLOSED_HEIGHT);
    }

    /**
     * The feature to frame for `slug`: its own, or for a union, which is not
     * drawn, its members' together. Undefined when there is nothing to frame.
     */
    function focusTarget(slug) {
        const feature = featuresBySlug.get(slug);
        if (feature || polity?.slug !== slug || !polity.memberSlugs) {
            return feature;
        }

        const geometries = polity.memberSlugs
            .map(memberSlug => featuresBySlug.get(memberSlug)?.geometry)
            .filter(Boolean);

        return geometries.length > 0
            ? {type: 'Feature', geometry: {type: 'GeometryCollection', geometries}}
            : undefined;
    }

    function focusPolity(feature) {
        const heightInVh = polity ? PANEL_OPEN_HEIGHT : PANEL_CLOSED_HEIGHT;

        if (feature) {
            // Fit against the height the container will END at, not the one it
            // has now, or the polity lands at the wrong zoom once the panel has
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
        }

        animateContainerHeight(heightInVh, PANEL_OPEN_HEIGHT);
    }

    function focusPolityImmediately(feature) {
        if (!feature) return;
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
        const hovered = politiesById.get(id);

        sceneRef.current?.setHighlight(hovered ? highlightClasses(hovered, groupIdsBySubGroupId) : '');

        setHoveredId(id);
        tooltip.showAt(event);
    }

    function handleLeave() {
        tooltip.hide();
        sceneRef.current?.setHighlight('');
        setHoveredId(null);
    }

    function handleSelect(event, feature) {
        event.stopPropagation();
        selectPolity(feature.properties.slug);
    }

    const handlersRef = useLatestRef({
        onHover: handleHover,
        onMove: event => tooltip.follow(event),
        onLeave: handleLeave,
        onSelect: handleSelect,
        onDetailNeeded: requestDetail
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
        scene.setShowAllGroups(showAllGroups);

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

    useEffect(() => {
        sceneRef.current?.setShowAllGroups(showAllGroups);
    }, [showAllGroups]);

    // Runs before the next effect, which renders the first data to arrive.
    useEffect(() => {
        const scene = sceneRef.current;
        if (!scene || resolutions.size === 0) return;

        scene.setResolutions(resolutions);
        if (hasDataRef.current) scene.render();
    }, [resolutions]);

    // Feed the scene, then move the camera if the selection changed.
    useEffect(() => {
        const scene = sceneRef.current;
        if (!scene || !features) return;

        scene.setData({features, politiesById, groupIdsBySubGroupId, currentSlug: currentPolitySlug});

        // The first geometry to arrive is placed, never animated to: opening
        // straight onto a polity should start there rather than fly there.
        if (!hasDataRef.current) {
            hasDataRef.current = true;

            if (currentPolitySlug) {
                focusPolityImmediately(focusTarget(currentPolitySlug));
            }

            previousPolitySlugRef.current = currentPolitySlug || null;
            scene.render();
            return;
        }

        scene.render();

        if (currentPolitySlug) {
            if (currentPolitySlug !== previousPolitySlugRef.current) {
                focusPolity(focusTarget(currentPolitySlug));
                previousPolitySlugRef.current = currentPolitySlug;
            }
        } else if (previousPolitySlugRef.current !== null) {
            expand();
            previousPolitySlugRef.current = null;
        }
    }, [features, politiesById, groupIdsBySubGroupId, currentPolitySlug]);

    function handleDimensionChange(event) {
        const next = event.target.value || '';
        setCurrentDimension(next);
        const url = currentPolitySlug ? polityUrl(currentPolitySlug, next) : globeUrl(next);

        // Use Inertia to visit the new URL without full page reload and preserve component state
        router.get(url, {}, { preserveState: true, preserveScroll: true });
    }

    function selectPolity(slug) {
        containerRef.current.style.height = currentPolitySlug ? `${PANEL_OPEN_HEIGHT}vh` : `${PANEL_CLOSED_HEIGHT}vh`;
        setCurrentPolitySlug(slug);
        router.get(getPolityUrl(slug), {}, { preserveState: true, preserveScroll: true, only: ["polity"] });
    }

    function getPolityUrl(slug) {
        return polityUrl(slug, currentDimension);
    }

    function handleExpand(event) {
        containerRef.current.style.height = `${PANEL_OPEN_HEIGHT}vh`;
        setCurrentPolitySlug('');
        router.get(globeUrl(currentDimension), {}, { preserveState: true, preserveScroll: true, only: ["polity"] });
    }

    return (
        <div className={currentPolitySlug ? 'polity-details' : 'explore'} style={{width: "100%", height: "100vh", display: "flex", flexDirection: "column"}}>
            {/* The scene owns this element's descendants and the <svg>'s class
                attribute; React must not render a class onto the <svg>. */}
            <div ref={containerRef} className="map">
                <MapControls
                    dimension={dimension}
                    currentDimension={currentDimension}
                    onDimensionChange={handleDimensionChange}
                    showAllGroups={showAllGroups}
                    onShowAllGroupsChange={setShowAllGroups}
                />

                <PolityLookup
                    polities={polityList}
                    value={currentPolitySlug}
                    onSelect={selectPolity}
                />

                <svg ref={svgRef} style={{width: "100%", height: "100%"}}/>
            </div>

            <Tooltip ref={tooltipRef} feature={hoveredFeature} polity={hoveredPolity} dimension={dimension} groups={hoveredGroups} subGroups={hoveredSubGroups}/>
            {polity != null ? <div className={"expand"}><button onClick={handleExpand}>Expand</button></div> : null}
            {polity != null ? <Almanach polity={polity} selectPolity={selectPolity} getPolityUrl={getPolityUrl}/> : null}
        </div>
    );
}
