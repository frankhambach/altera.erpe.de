import {describe, expect, it} from 'vitest';
import * as d3 from 'd3';
import {cross, dot, lonLatToVector} from '@/lib/geo/vector';
import {projectToSphere, rotationFromVectors} from '@/lib/geo/trackball';
import {fitRotationAndScale} from '@/lib/geo/fitFeature';
import {computeFeatureBounds} from '@/lib/geo/featureBounds';

/**
 * A square of `size` degrees centred on the given point.
 *
 * The ring is wound so that d3 reads the square as the interior. Wound the
 * other way it is the whole sphere minus the square, which is a valid polygon
 * and silently gives a centroid on the far side.
 */
function squareFeature(id, [lon, lat], size = 10) {
    const h = size / 2;

    return {
        type: 'Feature',
        properties: {id, slug: `f${id}`, name: `Feature ${id}`},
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

describe('vector', () => {
    it('lays the frame out the way the projection expects', () => {
        // +x towards (0E, 0N), +y towards (90E, 0N), +z towards the pole.
        expect(lonLatToVector([0, 0]).map(Math.round)).toEqual([1, 0, 0]);
        expect(lonLatToVector([90, 0]).map(Math.round)).toEqual([0, 1, 0]);
        expect(lonLatToVector([0, 90]).map(Math.round)).toEqual([0, 0, 1]);
    });

    it('produces unit vectors', () => {
        for (const point of [[0, 0], [37, -12], [-180, 85], [123, 45]]) {
            const v = lonLatToVector(point);
            expect(Math.sqrt(dot(v, v))).toBeCloseTo(1, 12);
        }
    });

    it('measures alignment with dot and perpendicularity with cross', () => {
        const a = lonLatToVector([0, 0]);
        const b = lonLatToVector([90, 0]);

        expect(dot(a, a)).toBeCloseTo(1, 12);
        expect(dot(a, b)).toBeCloseTo(0, 12);

        const c = cross(a, b);
        expect(dot(c, a)).toBeCloseTo(0, 12);
        expect(dot(c, b)).toBeCloseTo(0, 12);
    });
});

describe('trackball', () => {
    const viewport = {width: 400, height: 400, radius: 100};

    it('puts the centre of the globe at the pole facing the viewer', () => {
        expect(projectToSphere(200, 200, viewport)).toEqual([0, 0, 1]);
    });

    it('clamps points outside the silhouette to the rim', () => {
        // Far outside the disc: z collapses to 0 and the vector stays unit.
        const v = projectToSphere(1000, 200, viewport);

        expect(v[2]).toBe(0);
        expect(Math.sqrt(dot(v, v))).toBeCloseTo(1, 12);
    });

    it('reports no rotation between a point and itself', () => {
        const v = projectToSphere(230, 180, viewport);

        expect(rotationFromVectors(v, v).map(n => Math.round(n))).toEqual([0, 0, 0]);
    });

    it('reverses when the drag reverses', () => {
        const a = projectToSphere(180, 200, viewport);
        const b = projectToSphere(240, 200, viewport);

        const forward = rotationFromVectors(a, b);
        const backward = rotationFromVectors(b, a);

        expect(forward[0]).toBeCloseTo(-backward[0], 10);
        expect(forward[1]).toBeCloseTo(-backward[1], 10);
    });

    it('always returns a roll of zero, so the globe never tilts', () => {
        const a = projectToSphere(150, 170, viewport);
        const b = projectToSphere(260, 240, viewport);

        expect(rotationFromVectors(a, b)[2]).toBe(0);
    });
});

describe('fitRotationAndScale', () => {
    const viewport = {width: 1000, height: 1000, baseScale: 500, maxScale: 10};

    it('centres the feature by rotating its centroid to face the viewer', () => {
        const {rotation} = fitRotationAndScale(squareFeature(1, [40, 20]), viewport);

        // The spherical centroid of a lon/lat square sits a little off the
        // nominal latitude, so this is approximate by nature.
        expect(rotation[0]).toBeCloseTo(-40, 6);
        expect(rotation[1]).toBeCloseTo(-20, 1);
        expect(rotation[2]).toBe(0);
    });

    it('zooms in further for a smaller feature', () => {
        const big = fitRotationAndScale(squareFeature(1, [0, 0], 40), viewport);
        const small = fitRotationAndScale(squareFeature(2, [0, 0], 5), viewport);

        expect(small.scale).toBeGreaterThan(big.scale);
    });

    it('never zooms out past the resting size or in past the limit', () => {
        const huge = fitRotationAndScale(squareFeature(1, [0, 0], 170), viewport);
        const tiny = fitRotationAndScale(squareFeature(2, [0, 0], 0.05), viewport);

        expect(huge.scale).toBeGreaterThanOrEqual(1);
        expect(tiny.scale).toBeLessThanOrEqual(viewport.maxScale);
    });

    it('fits to the height it is given, not the one on screen', () => {
        // This is why focusing passes the height the panel will settle at.
        const tall = fitRotationAndScale(squareFeature(1, [0, 0], 20), viewport);
        const short = fitRotationAndScale(squareFeature(1, [0, 0], 20), {...viewport, height: 300});

        expect(short.scale).toBeLessThan(tall.scale);
    });
});

describe('computeFeatureBounds', () => {
    it('keys the caps by feature id and leaves the features alone', () => {
        const features = [squareFeature(7, [0, 0]), squareFeature(8, [90, 10])];
        const bounds = computeFeatureBounds(features);

        expect([...bounds.keys()]).toEqual([7, 8]);
        expect(features[0]._bounds).toBeUndefined();
    });

    it('centres the cap on the feature and sizes it to reach the corners', () => {
        const bounds = computeFeatureBounds([squareFeature(1, [0, 0], 10)]).get(1);

        expect(bounds.centerLonLat[0]).toBeCloseTo(0, 6);
        expect(bounds.centerLonLat[1]).toBeCloseTo(0, 6);

        // cosRadius is cos(angular radius); a wider feature has a wider cap.
        const wider = computeFeatureBounds([squareFeature(1, [0, 0], 40)]).get(1);
        expect(wider.cosRadius).toBeLessThan(bounds.cosRadius);
    });

    it('measures the box the feature fills when it faces the viewer', () => {
        // The bounding box d3 draws on a globe of radius 1 turned to face it.
        const square = squareFeature(1, [40, 30], 10);
        const bounds = computeFeatureBounds([square]).get(1);

        const [lon, lat] = bounds.centerLonLat;
        const facing = d3.geoPath(d3.geoOrthographic().rotate([-lon, -lat]).scale(1).translate([0, 0]));
        const [[x0, y0], [x1, y1]] = facing.bounds(square);

        expect(bounds.faceArea).toBeCloseTo((x1 - x0) * (y1 - y0), 6);
    });
});
