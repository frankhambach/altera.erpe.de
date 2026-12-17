import {describe, expect, it} from 'vitest';
import * as d3 from 'd3';
import {computeFeatureBounds} from '@/lib/geo/featureBounds';
import {createFeaturePath} from '@/lib/globe/featurePath';

/**
 * A square, wound so d3 reads the square itself as the interior. Its edges are
 * as short as real ones, so that drawing them straight makes no difference.
 */
function outlinedSquare([lon, lat], size = 1) {
    const h = size / 2;

    return {
        type: 'Feature',
        properties: {id: 1},
        geometry: {
            type: 'Polygon',
            coordinates: [[
                [lon - h, lat - h],
                [lon - h, lat + h],
                [lon + h, lat + h],
                [lon + h, lat - h],
                [lon - h, lat - h]
            ]]
        }
    };
}

function setUp(center) {
    const projection = d3.geoOrthographic().clipAngle(90).translate([500, 500]).scale(400);
    const feature = outlinedSquare(center);

    return {
        projection,
        feature,
        bounds: computeFeatureBounds([feature]).get(1),
        featurePath: createFeaturePath(projection)
    };
}

/** Corner points of a path; clipping may start the same ring elsewhere. */
const points = path => new Set(path.match(/-?[\d.]+,-?[\d.]+/g));

describe('createFeaturePath', () => {
    it('draws what d3 draws, with or without clipping', () => {
        for (const center of [[0, 0], [40, 30], [-70, 10], [89.8, 0]]) {
            const {projection, feature, bounds, featurePath} = setUp(center);

            expect(points(featurePath(feature, bounds))).toEqual(points(d3.geoPath(projection)(feature)));
            expect(featurePath.bounds(feature, bounds)).toEqual(d3.geoPath(projection).bounds(feature));
        }
    });

    it('cuts a feature off at the horizon', () => {
        const {feature, bounds, featurePath} = setUp([90, 0]);
        const [, [right]] = featurePath.bounds(feature, bounds);

        expect(right).toBeLessThanOrEqual(900.001);
        // Nothing of it is in view from the other side.
        const behind = setUp([180, 0]);
        expect(behind.featurePath(behind.feature, behind.bounds)).toBeNull();
    });

    it('follows the projection once updated', () => {
        const {projection, feature, bounds, featurePath} = setUp([0, 0]);

        projection.rotate([-30, 0]).scale(800).translate([100, 200]);
        featurePath.update();

        expect(points(featurePath(feature, bounds))).toEqual(points(d3.geoPath(projection)(feature)));
    });
});
