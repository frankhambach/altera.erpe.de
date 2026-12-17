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
 * Each entry also records `faceArea`, the area of the feature's bounding box
 * on a globe of radius 1 when the feature faces the viewer. Multiplied by the
 * square of the globe's radius, it estimates how much screen a polity covers
 * without projecting its outline, which is what lets the labels follow the
 * globe while it moves.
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
        const {east, north} = tangentAxes(centerLonLat);

        // The farthest point has the smallest cosine, so only one acos is needed.
        let minCosine = 1;

        // The bounding box of the feature seen face-on: an orthographic
        // projection centred on it is the plane spanned by these two axes.
        let minEast = Infinity, maxEast = -Infinity, minNorth = Infinity, maxNorth = -Infinity;

        d3.geoStream(feature, {
            point(lon, lat) {
                const point = lonLatToVector([lon, lat]);
                const cosine = dot(center, point);

                minCosine = Math.min(minCosine, cosine);

                // The far side of the globe is clipped away, as on screen.
                if (cosine <= 0) return;

                const x = dot(east, point);
                const y = dot(north, point);

                minEast = Math.min(minEast, x);
                maxEast = Math.max(maxEast, x);
                minNorth = Math.min(minNorth, y);
                maxNorth = Math.max(maxNorth, y);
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
            sinRadius: Math.sin(maxAngle),
            faceArea: maxEast > minEast ? (maxEast - minEast) * (maxNorth - minNorth) : 0
        });
    }

    return boundsById;
}

/** Unit vectors pointing east and north at a point on the globe. */
function tangentAxes([lon, lat]) {
    const λ = lon * Math.PI / 180;
    const φ = lat * Math.PI / 180;

    return {
        east: [-Math.sin(λ), Math.cos(λ), 0],
        north: [-Math.sin(φ) * Math.cos(λ), -Math.sin(φ) * Math.sin(λ), Math.cos(φ)]
    };
}
