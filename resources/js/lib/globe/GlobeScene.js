import * as d3 from 'd3';
import {lonLatToVector} from '@/lib/geo/vector';
import {getBaseScale} from '@/lib/geo/viewport';
import {createVisibilityTest} from '@/lib/globe/culling';
import {createLabelLayer} from '@/lib/globe/LabelLayer';
import {labelClasses, territoryClasses} from '@/lib/map/classNames';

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
 *   background · graticules · territories · selected outline · labels · shading
 */
export function createGlobeScene({svgElement, getViewport, camera, maxScale, getHandlers}) {
    const svg = d3.select(svgElement);

    const projection = d3.geoOrthographic()
        .rotate([0, -30])
        .clipAngle(90);

    const path = d3.geoPath(projection);

    svg.append('circle').attr('class', 'background').attr('fill', 'white');

    svg.append('g').attr('class', 'graticules')
        .append('path')
        .datum(d3.geoGraticule()())
        .attr('fill', 'none')
        .attr('stroke', '#999')
        .attr('stroke-opacity', 0.5)
        .attr('stroke-width', 0.5);

    const territoryLayer = svg.append('g').attr('class', 'territories');
    const selectionLayer = svg.append('g').attr('class', 'current-territories');
    const labelLayer = createLabelLayer(svg);

    const defs = svg.append('defs');
    const gradient = defs.append('radialGradient').attr('id', 'globeGradient')
        .attr('cx', '35%').attr('cy', '30%').attr('r', '75%');
    gradient.append('stop').attr('offset', '0%').attr('stop-color', '#ffffff').attr('stop-opacity', 0);
    gradient.append('stop').attr('offset', '100%').attr('stop-color', '#000000').attr('stop-opacity', 0.1);

    svg.append('circle').attr('class', 'shadow').attr('fill', 'url(#globeGradient)');

    let boundsById = new Map();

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
        const scale = baseScale * camera.scale;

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

        const isVisible = createVisibilityTest({
            viewVector: lonLatToVector(projection.invert([width / 2, height / 2])),
            cosVisible: Math.cos(visibleAngle),
            sinVisible: Math.sin(visibleAngle)
        });

        // Returning undefined for a culled feature clears its `d`, so the
        // browser has nothing to rasterise for the far side of the globe.
        svg.selectAll('path').attr('d', feature => {
            const bounds = boundsById.get(feature?.properties?.id);

            return isVisible(bounds) ? path(feature) : undefined;
        });

        labelLayer.render({
            projection,
            path,
            boundsById,
            isVisible,
            width,
            height,
            scale: camera.scale,
            maxScale
        });
    }

    return {
        render,

        /**
         * Paint everything sharing the hovered territory's groups.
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
         * Apply new data, classes or selection.
         *
         * Listeners are bound only to entering territories; classes and
         * geometry are applied to the merged selection, so there is one copy
         * of each. Handlers are read through `getHandlers` at call time rather
         * than captured, which is what lets them see current props without the
         * component mirroring anything into refs.
         */
        setData({territories, bounds, culturesById, groupIdsBySubGroupId, currentSlug}) {
            boundsById = bounds;

            const classContext = {culturesById, groupIdsBySubGroupId, currentSlug};

            territoryLayer.selectAll('path')
                .data(territories, feature => feature.properties.id)
                .join(enter => enter.append('path')
                    .on('mouseover', (event, feature) => getHandlers().onHover(event, feature))
                    .on('mousemove', event => getHandlers().onMove(event))
                    .on('mouseout', () => getHandlers().onLeave())
                    .on('click', (event, feature) => getHandlers().onSelect(event, feature)))
                .attr('class', feature => territoryClasses(feature, classContext))
                .attr('d', path);

            const selected = territories.filter(feature => feature.properties.slug === currentSlug);

            selectionLayer.selectAll('path')
                .data(selected, feature => feature.properties.id)
                .join('path')
                .attr('class', 'current-territory');

            // Labels are placed greedily, so order is priority: the selected
            // country first, then largest to smallest.
            const byPriority = [
                ...selected,
                ...territories
                    .filter(feature => feature.properties.slug !== currentSlug)
                    .sort((a, b) => d3.geoArea(b) - d3.geoArea(a))
            ];

            labelLayer.setData(byPriority, {
                classFor: feature => labelClasses(feature, classContext)
            });
        },

        destroy() {
            svg.selectAll('*').remove();
        }
    };
}
