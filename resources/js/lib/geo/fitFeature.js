import * as d3 from 'd3';

/** Fraction of the viewport a focused feature is allowed to fill. */
const FILL_RATIO = 0.8;

/**
 * Rotation and zoom level that centre `feature` and fit it to the viewport.
 *
 * The bounds are measured through a throwaway projection at the *target*
 * rotation, because measuring them through the live projection would report
 * the feature's current, foreshortened extent instead.
 *
 * `height` is the height the container will have once any panel animation has
 * settled, which is not necessarily its height right now.
 */
export function fitRotationAndScale(feature, {width, height, baseScale, maxScale}) {
    const centroid = d3.geoCentroid(feature.geometry);
    const rotation = [-centroid[0], -centroid[1], 0];

    const projection = d3.geoOrthographic()
        .rotate(rotation)
        .scale(baseScale);

    const [[x0, y0], [x1, y1]] = d3.geoPath(projection).bounds(feature.geometry);

    const dx = x1 - x0;
    const dy = y1 - y0;

    const scale = Math.max(1, Math.min(maxScale, Math.min(width / dx, height / dy) * FILL_RATIO));

    return {rotation, scale};
}
