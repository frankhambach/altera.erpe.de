import * as d3 from 'd3';
import {dot, lonLatToVector} from '@/lib/geo/vector';

/**
 * Precompute a spherical bounding cap for each feature.
 *
 * Culling a feature against the visible hemisphere needs its centre and its
 * angular radius, and walking every coordinate to find them is far too slow to
 * do per frame. This runs once, when the GeoJSON arrives.
 *
 * Returns a lookup keyed by feature id rather than writing onto the features.
 * The fetched GeoJSON stays untouched, and a missing entry is then an ordinary
 * absent key rather than a silently undefined property on someone else's data.
 *
 * `knownBounds` are the bounds of the same features at another resolution.
 * Their centres are reused: finding the centre is most of the work, and any
 * point near the middle will do for a cap.
 */
export function computeFeatureBounds(features, knownBounds = new Map()) {
    const boundsById = new Map();

    for (const feature of features) {
        const known = knownBounds.get(feature.properties.id);
        const centerLonLat = known?.centerLonLat ?? d3.geoCentroid(feature);
        const center = known?.center ?? lonLatToVector(centerLonLat);

        // The farthest point has the smallest cosine, so only one acos is needed.
        let minCosine = 1;

        d3.geoStream(feature, {
            point(lon, lat) {
                minCosine = Math.min(minCosine, dot(center, lonLatToVector([lon, lat])));
            },
            lineStart() {},
            lineEnd() {},
            polygonStart() {},
            polygonEnd() {},
            sphere() {}
        });

        const maxAngle = Math.acos(Math.max(-1, minCosine));

        boundsById.set(feature.properties.id, {
            centerLonLat,
            center,
            // Widest angle at which any part of the cap can still be on screen.
            cosLimit: Math.cos(Math.PI / 2 + maxAngle),
            cosRadius: Math.cos(maxAngle),
            sinRadius: Math.sin(maxAngle)
        });
    }

    return boundsById;
}
