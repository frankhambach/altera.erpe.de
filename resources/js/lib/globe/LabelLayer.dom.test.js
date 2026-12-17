import {beforeEach, describe, expect, it} from 'vitest';
import * as d3 from 'd3';
import {createLabelLayer, estimateArea} from '@/lib/globe/LabelLayer';
import {getBaseScale} from '@/lib/geo/viewport';

const VIEWPORT = {width: 1000, height: 1000, scale: 1, maxScale: 10};

function feature(id, name, [x, y], size = 400) {
    return {
        properties: {id, name},
        // Where this feature sits on screen, for the stubs below.
        _screen: {x, y, size}
    };
}

/**
 * Stand-ins for the projection and path generator.
 *
 * The layer only asks two things of them: where a feature's centre lands, and
 * how large its outline is. Supplying those directly keeps the test about label
 * placement rather than about map projection.
 */
function stubs(boundsById) {
    const projection = ([lon, lat]) => [lon, lat];

    const path = {
        bounds(f) {
            const {x, y, size} = f._screen;
            return [[x - size / 2, y - size / 2], [x + size / 2, y + size / 2]];
        }
    };

    return {projection, path, boundsById, isVisible: () => true, ...VIEWPORT};
}

/** Bounds keyed by id, whose centre the projection stub maps straight through. */
function boundsFor(features) {
    return new Map(features.map(f => [f.properties.id, {centerLonLat: [f._screen.x, f._screen.y]}]));
}

function render(features, overrides = {}) {
    const svg = d3.select(document.body).append('svg');
    const layer = createLabelLayer(svg);

    layer.setData(features, {classFor: () => 'label'});
    layer.render({...stubs(boundsFor(features)), ...overrides});

    return [...svg.selectAll('g.labels text').nodes()].map(node => ({
        name: node.textContent,
        shown: node.style.display !== 'none',
        x: node.getAttribute('x'),
        fontSize: node.getAttribute('font-size')
    }));
}

function visible(results) {
    return results.filter(r => r.shown).map(r => r.name);
}

beforeEach(() => {
    document.body.innerHTML = '';
});

describe('createLabelLayer', () => {
    it('creates one text element per feature, in the order given', () => {
        const results = render([
            feature(1, 'First', [200, 200]),
            feature(2, 'Second', [800, 800])
        ]);

        expect(results.map(r => r.name)).toEqual(['First', 'Second']);
    });

    it('places labels that do not collide', () => {
        const results = render([
            feature(1, 'Alpha', [150, 150]),
            feature(2, 'Beta', [850, 850])
        ]);

        expect(visible(results)).toEqual(['Alpha', 'Beta']);
    });

    it('hides the later of two labels competing for the same space', () => {
        // Placement is greedy, so whichever came first in the data wins.
        const results = render([
            feature(1, 'Winner', [500, 500]),
            feature(2, 'Loser', [505, 502])
        ]);

        expect(visible(results)).toEqual(['Winner']);
    });

    it('lets the caller decide who wins by ordering the data', () => {
        const first = render([feature(1, 'A', [500, 500]), feature(2, 'B', [505, 502])]);
        const swapped = render([feature(2, 'B', [505, 502]), feature(1, 'A', [500, 500])]);

        expect(visible(first)).toEqual(['A']);
        expect(visible(swapped)).toEqual(['B']);
    });

    it('hides labels for polities too small to carry one', () => {
        const results = render([feature(1, 'Tiny', [500, 500], 5)]);

        expect(visible(results)).toEqual([]);
    });

    it('hides labels the visibility test rejects', () => {
        const results = render([feature(1, 'Hidden', [500, 500])], {isVisible: () => false});

        expect(visible(results)).toEqual([]);
    });

    it('sizes the text with the polity, within limits', () => {
        // Both below the size at which the font size saturates at its maximum.
        const small = render([feature(1, 'Small', [500, 500], 60)]);
        const large = render([feature(1, 'Large', [500, 500], 120)]);

        expect(Number(small[0].fontSize)).toBeLessThan(Number(large[0].fontSize));
        expect(Number(large[0].fontSize)).toBeLessThanOrEqual(20);
        expect(Number(small[0].fontSize)).toBeGreaterThanOrEqual(12);
    });

    it('shows more labels as the globe is zoomed in', () => {
        // Small enough to fall below the cutoff at rest, but not when zoomed.
        const features = [feature(1, 'Middling', [500, 500], 25)];

        expect(visible(render(features, {scale: 1}))).toEqual([]);
        expect(visible(render(features, {scale: 10}))).toEqual(['Middling']);
    });
});

describe('createLabelLayer while the globe moves', () => {
    /** Bounds for the estimate: centre facing the viewer, a box of `faceArea`. */
    function estimatedBounds(features, faceArea) {
        return new Map(features.map(f => [f.properties.id, {
            centerLonLat: [f._screen.x, f._screen.y],
            center: [1, 0, 0],
            faceArea
        }]));
    }

    const estimating = {
        measure: 'estimate',
        viewVector: [1, 0, 0],
        radius: 100,
        path: {bounds: () => { throw new Error('the estimate must not project outlines'); }}
    };

    it('sizes the polities by estimate without projecting their outlines', () => {
        const features = [feature(1, 'Large', [500, 500])];

        expect(visible(render(features, {...estimating, boundsById: estimatedBounds(features, 1)}))).toEqual(['Large']);
        expect(visible(render(features, {...estimating, boundsById: estimatedBounds(features, 0.001)}))).toEqual([]);
    });

    it('keeps the font size a label appeared with until the globe rests', () => {
        const svg = d3.select(document.body).append('svg');
        const layer = createLabelLayer(svg);
        const features = [feature(1, 'Steady', [500, 500], 120)];
        const fontSize = () => svg.select('text').attr('font-size');

        layer.setData(features, {classFor: () => 'label'});
        layer.render({...stubs(boundsFor(features)), ...estimating, boundsById: estimatedBounds(features, 1)});
        const appeared = fontSize();

        layer.render({...stubs(boundsFor(features)), ...estimating, boundsById: estimatedBounds(features, 0.5)});
        expect(fontSize()).toBe(appeared);

        layer.render(stubs(boundsFor(features)));
        expect(fontSize()).not.toBe(appeared);
    });

    it('hides a label once a later layout no longer places it', () => {
        const svg = d3.select(document.body).append('svg');
        const layer = createLabelLayer(svg);
        const features = [feature(1, 'Passing', [500, 500])];

        layer.setData(features, {classFor: () => 'label'});
        layer.render(stubs(boundsFor(features)));
        layer.render({...stubs(boundsFor(features)), isVisible: () => false});

        expect(svg.select('text').style('display')).toBe('none');
    });
});

describe('estimateArea', () => {
    const bounds = {center: [1, 0, 0], faceArea: 0.01};

    it('scales the face-on box with the square of the radius', () => {
        expect(estimateArea(bounds, {viewVector: [1, 0, 0], radius: 200}))
            .toBeCloseTo(4 * estimateArea(bounds, {viewVector: [1, 0, 0], radius: 100}), 10);
    });

    it('shrinks a polity as it turns towards the rim', () => {
        const sixtyDegrees = [Math.cos(Math.PI / 3), Math.sin(Math.PI / 3), 0];

        expect(estimateArea(bounds, {viewVector: sixtyDegrees, radius: 100})).toBeCloseTo(50, 10);
        expect(estimateArea(bounds, {viewVector: [0, 1, 0], radius: 100})).toBeCloseTo(0, 10);
    });
});

describe('getBaseScale', () => {
    it('measures the window rather than any container', () => {
        // This is why the globe keeps its size when the detail panel opens.
        expect(getBaseScale()).toBeCloseTo(Math.min(window.innerWidth, window.innerHeight) / 2.2, 10);
    });
});
