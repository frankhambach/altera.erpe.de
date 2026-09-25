import {describe, expect, it} from 'vitest';
import {createResolutionGate} from '@/hooks/useTerritories';

/** Apply resolutions in the order their responses arrive; report what stuck. */
function applied(arrivalOrder) {
    const accepts = createResolutionGate();

    return arrivalOrder.filter(rank => accepts(rank));
}

describe('createResolutionGate', () => {
    // Rank 0 is the coarse geometry, rank 1 the fine one.

    it('takes the coarse geometry first, then upgrades', () => {
        expect(applied([0, 1])).toEqual([0, 1]);
    });

    it('refuses coarse geometry arriving after fine geometry', () => {
        // The two requests run in parallel, and on a warm cache the smaller
        // coarse file routinely lands second. Applying it would undo the detail.
        expect(applied([1, 0])).toEqual([1]);
    });

    it('applies a resolution once, however often it is offered', () => {
        expect(applied([1, 1, 1])).toEqual([1]);
        expect(applied([0, 0, 1, 1])).toEqual([0, 1]);
    });

    it('always ends on the finest resolution offered', () => {
        for (const order of [[0, 1], [1, 0], [0, 0, 1], [1, 1, 0]]) {
            expect(applied(order).pop()).toBe(1);
        }
    });

    it('gives each loader its own gate', () => {
        const first = createResolutionGate();
        const second = createResolutionGate();

        expect(first(1)).toBe(true);
        // The second gate has seen nothing, so the coarse geometry is new to it.
        expect(second(0)).toBe(true);
        expect(first(0)).toBe(false);
    });
});
