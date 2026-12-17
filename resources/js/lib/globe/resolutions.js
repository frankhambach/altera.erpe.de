/**
 * The geometries the globe can be drawn with, coarsest first.
 *
 * `maxRadius` is the largest globe, as its radius in pixels, that a geometry
 * still looks right on. Choosing by size on screen rather than by zoom level
 * means a phone, whose globe is small, rarely needs the finer files at all.
 *
 * The choice does not depend on whether the globe is moving: swapping in finer
 * shapes at the end of every drag would cost one very slow frame each time.
 */
export const RESOLUTIONS = [
    {file: 'polities.d3.low.geojson', maxRadius: 800},
    {file: 'polities.d3.medium.geojson', maxRadius: 1500},
    {file: 'polities.d3.high.geojson', maxRadius: Infinity}
];

/** The rank of the coarsest geometry that is good enough for `radius`. */
export function rankForRadius(radius) {
    return RESOLUTIONS.findIndex(({maxRadius}) => radius <= maxRadius);
}

/**
 * Choose what to draw from what has been loaded, a Map keyed by rank.
 *
 * When the right geometry is missing, a finer one is merely slower, so it is
 * preferred over a coarser one. `isSufficient` is false when the choice is
 * coarser than it should be, or when nothing is loaded (`rank` is undefined).
 */
export function pickResolution(loaded, radius) {
    const wanted = rankForRadius(radius);
    const ranks = [...loaded.keys()].sort((a, b) => a - b);

    const rank = ranks.find(candidate => candidate >= wanted) ?? ranks.at(-1);

    return {rank, isSufficient: rank !== undefined && rank >= wanted};
}
