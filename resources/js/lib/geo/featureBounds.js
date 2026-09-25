import * as d3 from 'd3';
import {dot, lonLatToVector} from '@/lib/geo/vector';

/**
 * Precompute a spherical bounding cap for each feature.
 *
 * Culling a feature against the visible hemisphere needs its centre and its
 * angular radius, and walking every coordinate to find them is far too slow to
 * do per frame. This runs once, when the GeoJSON arrives.
 *
 * The cap is stored on `feature._bounds`, which mutates the fetched GeoJSON in
 * place. That is how the renderer reads it today; moving it to a lookup keyed
 * by feature id is left for when the scene owns rendering.
 */
export function computeFeatureBounds(features) {
    for (const feature of features) {
        const centerLonLat = d3.geoCentroid(feature);
        const center = lonLatToVector(centerLonLat);

        let maxAngle = 0;

        d3.geoStream(feature, {
            point(lon, lat) {
                const angle = Math.acos(
                    Math.max(-1, Math.min(1, dot(center, lonLatToVector([lon, lat]))))
                );

                if (angle > maxAngle) {
                    maxAngle = angle;
                }
            },
            lineStart() {},
            lineEnd() {},
            polygonStart() {},
            polygonEnd() {},
            sphere() {}
        });

        feature._bounds = {
            centerLonLat,
            center,
            // Widest angle at which any part of the cap can still be on screen.
            cosLimit: Math.cos(Math.PI / 2 + maxAngle),
            cosRadius: Math.cos(maxAngle),
            sinRadius: Math.sin(maxAngle)
        };
    }

    return features;
}
