import * as d3 from 'd3';
import {lonLatToVector} from '@/lib/geo/vector';
import {getBaseScale} from '@/lib/geo/viewport';
import {createVisibilityTest} from '@/lib/globe/culling';
import {createFeaturePath} from '@/lib/globe/featurePath';
import {createLabelLayer} from '@/lib/globe/LabelLayer';
import {pickResolution} from '@/lib/globe/resolutions';
import {labelClasses, polityClasses} from '@/lib/map/classNames';

/** How long the globe has to rest, in milliseconds, before its labels are measured exactly. */
const LABEL_DELAY = 150;

/**
 * Everything drawn inside the map's <svg>.
 *
 * The scene is built once and then updated, which is the point of it. The code
 * this replaces created and updated in the same pass, re-running on every data
 * change, so it needed guards on each layer to avoid appending twice, a probe
 * of the DOM to work out whether it was the first run, and mirrors of its props
 * in refs because listeners bound on one pass outlived the closures of the
 * next. None of that is needed when construction happens once and the data
 * arrives through `setData`.
 *
 * React owns nothing inside this element; the scene owns nothing outside it.
 *
 * Layers are appended in paint order and never reordered:
 *   background · graticules · polities · selected outline · labels · shading
 */
export function createGlobeScene({svgElement, getViewport, camera, maxScale, getHandlers}) {
    const svg = d3.select(svgElement);

    const projection = d3.geoOrthographic()
        .rotate([0, -30])
        .clipAngle(90);

    const featurePath = createFeaturePath(projection);

    svg.append('circle').attr('class', 'background').attr('fill', 'white');

    const graticule = svg.append('g').attr('class', 'graticules')
        .append('path')
        .datum(d3.geoGraticule()())
        .attr('fill', 'none')
        .attr('stroke', '#999')
        .attr('stroke-opacity', 0.5)
        .attr('stroke-width', 0.5);

    const polityLayer = svg.append('g').attr('class', 'polities');
    const selectionLayer = svg.append('g').attr('class', 'current-polities');
    const labelLayer = createLabelLayer(svg);

    const defs = svg.append('defs');
    const gradient = defs.append('radialGradient').attr('id', 'globeGradient')
        .attr('cx', '35%').attr('cy', '30%').attr('r', '75%');
    gradient.append('stop').attr('offset', '0%').attr('stop-color', '#ffffff').attr('stop-opacity', 0);
    gradient.append('stop').attr('offset', '100%').attr('stop-color', '#000000').attr('stop-opacity', 0.1);

    svg.append('circle').attr('class', 'shadow').attr('fill', 'url(#globeGradient)');

    // The loaded geometries by rank, as useFeatures supplies them. The elements
    // are bound to the first one that arrived; which one is drawn is decided in
    // each render.
    let resolutions = new Map();

    let drawnView = null;
    let labelTimer = null;

    // Highlight classes live on the <svg>, which React never gives a class to.
    // They have to share one element: the generated stylesheet matches compound
    // selectors such as `.active-g-all.active-sg139`.
    let highlightClassNames = '';
    let showAllGroups = false;

    function applyHighlightClasses() {
        svg.attr('class', [showAllGroups ? 'active-g-all' : '', highlightClassNames]
            .join(' ')
            .trim());
    }

    function render() {
        const {width, height} = getViewport();
        const baseScale = getBaseScale();
        const cameraScale = camera.scale;
        const scale = baseScale * cameraScale;

        // The background disc and the shading on top of it.
        svg.selectAll('circle')
            .attr('cx', width / 2)
            .attr('cy', height / 2)
            .attr('r', scale);

        projection
            .translate([width / 2, height / 2])
            .rotate(camera.rotation)
            .scale(scale);

        // How much of the sphere this viewport can see at the current zoom.
        const viewportRadius = Math.sqrt(width * width + height * height) / 2;
        const visibleAngle = Math.asin(Math.min(1, viewportRadius / scale));

        const viewVector = lonLatToVector(projection.invert([width / 2, height / 2]));
        const isVisible = createVisibilityTest({
            viewVector,
            cosVisible: Math.cos(visibleAngle),
            sinVisible: Math.sin(visibleAngle)
        });

        featurePath.update();

        graticule.attr('d', lines => featurePath(lines));

        const {rank, isSufficient} = pickResolution(resolutions, scale);
        if (!isSufficient) {
            getHandlers().onDetailNeeded(scale);
        }

        const resolution = resolutions.get(rank);
        if (!resolution) return;

        const {featuresById, bounds: boundsById} = resolution;

        // Returning undefined for a culled feature clears its `d`, so the
        // browser has nothing to rasterise for the far side of the globe.
        function outline({properties: {id}}) {
            const bounds = boundsById.get(id);

            return bounds && isVisible(bounds) ? featurePath(featuresById.get(id), bounds) : undefined;
        }

        polityLayer.selectAll('path').attr('d', outline);
        selectionLayer.selectAll('path').attr('d', outline);

        function layOutLabels(measure) {
            labelLayer.render({
                projection,
                path: {bounds: ({properties: {id}}) => featurePath.bounds(featuresById.get(id), boundsById.get(id))},
                boundsById,
                isVisible,
                viewVector,
                width,
                height,
                scale: cameraScale,
                maxScale,
                radius: scale,
                measure
            });
        }

        // Measuring every visible polity exactly costs about as much as
        // drawing the globe, so while the view is changing, or has only just
        // changed, the labels follow an estimate and are measured once the
        // globe has rested. New data on a resting globe is measured at once.
        const view = [...camera.rotation, scale, width, height].join();
        const hasMoved = drawnView !== null && view !== drawnView;
        drawnView = view;

        clearTimeout(labelTimer);

        if (hasMoved || labelTimer !== null) {
            layOutLabels('estimate');
            labelTimer = setTimeout(() => {
                labelTimer = null;
                layOutLabels('exact');
            }, LABEL_DELAY);
        } else {
            labelTimer = null;
            layOutLabels('exact');
        }
    }

    return {
        render,

        /**
         * Paint everything sharing the hovered polity's groups.
         *
         * Pass '' to clear. The class list is rebuilt from scratch each time
         * rather than edited in place, so there is nothing to parse back out
         * and no way for a stale token to survive.
         */
        setHighlight(classNames) {
            highlightClassNames = classNames;
            applyHighlightClasses();
        },

        /** The "show all groups" switch, which colours every family at once. */
        setShowAllGroups(enabled) {
            showAllGroups = enabled;
            applyHighlightClasses();
        },

        /**
         * Supply the geometries loaded so far. Takes effect on the next render.
         *
         * Kept apart from `setData` because finer geometry changes neither the
         * elements nor their classes, only the shapes drawn into them.
         */
        setResolutions(loaded) {
            resolutions = loaded;
        },

        /**
         * Apply new data, classes or selection.
         *
         * Listeners are bound only to entering features; classes and
         * geometry are applied to the merged selection, so there is one copy
         * of each. Handlers are read through `getHandlers` at call time rather
         * than captured, which is what lets them see current props without the
         * component mirroring anything into refs.
         */
        setData({features, politiesById, groupIdsBySubGroupId, currentSlug}) {
            const classContext = {politiesById, groupIdsBySubGroupId, currentSlug};

            polityLayer.selectAll('path')
                .data(features, feature => feature.properties.id)
                .join(enter => enter.append('path')
                    .on('mouseover', (event, feature) => getHandlers().onHover(event, feature))
                    .on('mousemove', event => getHandlers().onMove(event))
                    .on('mouseout', () => getHandlers().onLeave())
                    .on('click', (event, feature) => getHandlers().onSelect(event, feature)))
                .attr('class', feature => polityClasses(feature, classContext));

            const selected = features.filter(feature => feature.properties.slug === currentSlug);

            selectionLayer.selectAll('path')
                .data(selected, feature => feature.properties.id)
                .join('path')
                .attr('class', 'current-polity');

            // Labels are placed greedily, so order is priority: the selected
            // polity first, then largest to smallest.
            const areas = new Map(features.map(feature => [feature, d3.geoArea(feature)]));
            const byPriority = [
                ...selected,
                ...features
                    .filter(feature => feature.properties.slug !== currentSlug)
                    .sort((a, b) => areas.get(b) - areas.get(a))
            ];

            labelLayer.setData(byPriority, {
                classFor: feature => labelClasses(feature, classContext)
            });
        },

        destroy() {
            clearTimeout(labelTimer);
            svg.selectAll('*').remove();
        }
    };
}
