import {describe, expect, it} from 'vitest';
import {createVisibilityTest, LABEL_VISIBILITY_MARGIN} from '@/lib/globe/culling';
import {lonLatToVector} from '@/lib/geo/vector';
import {computeFeatureBounds} from '@/lib/geo/featureBounds';

/** A small square, wound so d3 reads the square itself as the interior. */
function squareFeature(id, [lon, lat], size = 10) {
    const h = size / 2;

    return {
        type: 'Feature',
        properties: {id},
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

function boundsFor(point) {
    return computeFeatureBounds([squareFeature(1, point)]).get(1);
}

/** Looking at (0N, 0E), with the viewport covering most of the hemisphere. */
function testLookingAtOrigin(visibleAngle = Math.PI / 2) {
    return createVisibilityTest({
        viewVector: lonLatToVector([0, 0]),
        cosVisible: Math.cos(visibleAngle),
        sinVisible: Math.sin(visibleAngle)
    });
}

describe('createVisibilityTest', () => {
    it('keeps what is facing the viewer', () => {
        expect(testLookingAtOrigin()(boundsFor([0, 0]))).toBe(true);
    });

    it('drops what is behind the globe', () => {
        expect(testLookingAtOrigin()(boundsFor([180, 0]))).toBe(false);
        expect(testLookingAtOrigin()(boundsFor([150, 0]))).toBe(false);
    });

    it('keeps something straddling the horizon', () => {
        // Its centre is just past 90 degrees away, but the cap still reaches round.
        expect(testLookingAtOrigin()(boundsFor([92, 0]))).toBe(true);
    });

    it('treats anything without a cap as visible', () => {
        // The graticule has no bounds and must always be drawn.
        expect(testLookingAtOrigin()(undefined)).toBe(true);
    });

    it('drops labels earlier than shapes, by the label margin', () => {
        const isVisible = testLookingAtOrigin();
        // Far enough round that the margin rejects it but the shape test does not.
        const nearTheRim = boundsFor([88, 0]);

        expect(isVisible(nearTheRim)).toBe(true);
        expect(isVisible(nearTheRim, LABEL_VISIBILITY_MARGIN)).toBe(false);
    });

    it('shows less when the viewport covers less of the sphere', () => {
        const wide = testLookingAtOrigin(Math.PI / 2);
        const narrow = testLookingAtOrigin(Math.PI / 12);
        const offCentre = boundsFor([40, 0]);

        expect(wide(offCentre)).toBe(true);
        expect(narrow(offCentre)).toBe(false);
    });
});
