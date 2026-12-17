import {describe, expect, it} from 'vitest';
import {addResolution} from '@/hooks/useFeatures';

const EMPTY = {features: null, resolutions: new Map()};

/** One small triangle near (0, 0), shifted east by `offset` degrees. */
function triangles(offset = 0) {
    return [{
        type: 'Feature',
        properties: {id: 7},
        geometry: {type: 'Polygon', coordinates: [[[offset, 0], [offset, 1], [offset + 1, 0], [offset, 0]]]}
    }];
}

describe('addResolution', () => {
    it('keeps the first geometry as the features, whatever arrives later', () => {
        const first = triangles();
        const second = triangles(0.1);
        const data = addResolution(addResolution(EMPTY, 1, first), 0, second);

        expect(data.features).toBe(first);
        expect(data.resolutions.get(0).featuresById.get(7)).toBe(second[0]);
        expect(data.resolutions.get(1).featuresById.get(7)).toBe(first[0]);
    });

    it('gives every resolution its own caps around a shared centre', () => {
        const data = addResolution(addResolution(EMPTY, 0, triangles()), 1, triangles(0.5));
        const coarse = data.resolutions.get(0).bounds.get(7);
        const fine = data.resolutions.get(1).bounds.get(7);

        expect(fine.center).toBe(coarse.center);
        // The shifted triangle reaches farther from that centre.
        expect(fine.sinRadius).toBeGreaterThan(coarse.sinRadius);
    });

    it('does not change the data it was given', () => {
        addResolution(EMPTY, 0, triangles());

        expect(EMPTY.resolutions.size).toBe(0);
    });
});
