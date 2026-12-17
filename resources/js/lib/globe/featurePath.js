import * as d3 from 'd3';
import {dot, lonLatToVector} from '@/lib/geo/vector';

/**
 * Up to this globe radius, in pixels, edges are drawn straight.
 *
 * d3 otherwise checks every edge for whether it should bend with the globe.
 * The longest edges span about five degrees, and on a globe this size they
 * would bend by less than two pixels.
 */
const STRAIGHT_EDGES_MAX_RADIUS = 1500;

/** d3's own default, in pixels, for how far an edge may stray from its curve. */
const EDGE_PRECISION = Math.SQRT1_2;

/**
 * Path generator for features on an orthographic `projection`.
 *
 * Clipping at the horizon is what d3 spends most of its time on, and it does
 * so for every polygon. Only the features near the rim need it; the ones
 * entirely on the near side go through a copy of the projection that leaves it
 * out, and on a small globe leaves out bending the edges too. That takes less
 * than half as long.
 *
 * Call `update()` after changing the projection. A feature drawn without its
 * bounding cap, such as the graticule, is always clipped.
 */
export function createFeaturePath(projection) {
    const unclippedProjection = d3.geoOrthographic().preclip(stream => stream);

    const clippedPath = d3.geoPath(projection);
    const unclippedPath = d3.geoPath(unclippedProjection);

    let viewVector = null;

    function pathFor(bounds) {
        // In front of the horizon by more than the cap's own radius.
        const isInFront = bounds
            && bounds.cosRadius > 0
            && dot(viewVector, bounds.center) > bounds.sinRadius;

        return isInFront ? unclippedPath : clippedPath;
    }

    function featurePath(feature, bounds) {
        return pathFor(bounds)(feature);
    }

    featurePath.bounds = (feature, bounds) => pathFor(bounds).bounds(feature);

    featurePath.update = () => {
        unclippedProjection
            .translate(projection.translate())
            .rotate(projection.rotate())
            .scale(projection.scale())
            .precision(projection.scale() > STRAIGHT_EDGES_MAX_RADIUS ? EDGE_PRECISION : 0);

        viewVector = lonLatToVector(projection.invert(projection.translate()));
    };

    featurePath.update();

    return featurePath;
}
