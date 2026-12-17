import {describe, expect, it} from 'vitest';
import {pickResolution, rankForRadius, RESOLUTIONS} from '@/lib/globe/resolutions';

const [LOW, MEDIUM, HIGH] = RESOLUTIONS.keys();

const loaded = (...ranks) => new Map(ranks.map(rank => [rank, {}]));

describe('rankForRadius', () => {
    it('asks for finer geometry as the globe grows', () => {
        expect(rankForRadius(400)).toBe(LOW);
        expect(rankForRadius(RESOLUTIONS[LOW].maxRadius)).toBe(LOW);
        expect(rankForRadius(RESOLUTIONS[LOW].maxRadius + 1)).toBe(MEDIUM);
        expect(rankForRadius(100000)).toBe(HIGH);
    });
});

describe('pickResolution', () => {
    it('draws the coarsest geometry that is good enough', () => {
        expect(pickResolution(loaded(HIGH, LOW, MEDIUM), 400)).toEqual({rank: LOW, isSufficient: true});
        expect(pickResolution(loaded(HIGH, LOW, MEDIUM), 100000)).toEqual({rank: HIGH, isSufficient: true});
    });

    it('falls back to finer geometry before coarser', () => {
        expect(pickResolution(loaded(LOW, HIGH), 1000)).toEqual({rank: HIGH, isSufficient: true});
    });

    it('makes do with the finest there is, and says it is not enough', () => {
        expect(pickResolution(loaded(LOW, MEDIUM), 100000)).toEqual({rank: MEDIUM, isSufficient: false});
    });

    it('reports that nothing is loaded', () => {
        expect(pickResolution(loaded(), 400)).toEqual({rank: undefined, isSufficient: false});
    });
});
