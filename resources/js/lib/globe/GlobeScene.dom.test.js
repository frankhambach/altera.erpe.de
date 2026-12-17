import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {addResolution} from '@/hooks/useFeatures';
import {createGlobeScene} from '@/lib/globe/GlobeScene';

/** A square of `size` degrees around (0N, 0E), wound for d3. */
function land(size) {
    const h = size / 2;

    return [{
        type: 'Feature',
        properties: {id: 1, name: 'Land', slug: 'land'},
        geometry: {type: 'Polygon', coordinates: [[[-h, -h], [-h, h], [h, h], [h, -h], [-h, -h]]]}
    }];
}

function buildScene() {
    const svgElement = document.body.appendChild(document.createElementNS('http://www.w3.org/2000/svg', 'svg'));
    const camera = {rotation: [0, 0, 0], scale: 1};
    const onDetailNeeded = vi.fn();

    const scene = createGlobeScene({
        svgElement,
        getViewport: () => ({width: 1000, height: 1000}),
        camera,
        maxScale: 10,
        getHandlers: () => ({onDetailNeeded})
    });

    function load(data) {
        scene.setResolutions(data.resolutions);
        scene.setData({features: data.features, politiesById: new Map(), groupIdsBySubGroupId: new Map(), currentSlug: ''});
        scene.render();
    }

    return {
        scene,
        camera,
        onDetailNeeded,
        load,
        outline: () => svgElement.querySelector('.polities path').getAttribute('d'),
        labelsShown: () => svgElement.querySelector('.labels text').style.display !== 'none',
        labelX: () => svgElement.querySelector('.labels text').getAttribute('x')
    };
}

const low = addResolution({features: null, resolutions: new Map()}, 0, land(20));

/** The low resolution, with sizes for the estimate that rule every label out. */
function underestimated() {
    const [[rank, resolution]] = low.resolutions;
    const bounds = new Map([...resolution.bounds].map(([id, b]) => [id, {...b, faceArea: 0}]));

    return {features: low.features, resolutions: new Map([[rank, {...resolution, bounds}]])};
}

beforeEach(() => vi.useFakeTimers());

afterEach(() => {
    vi.useRealTimers();
    document.body.innerHTML = '';
});

describe('createGlobeScene labels', () => {
    it('labels the first data at once', () => {
        const {load, labelsShown} = buildScene();
        load(low);

        expect(labelsShown()).toBe(true);
    });

    it('keeps the labels on the globe while it moves', () => {
        const {scene, camera, load, labelsShown, labelX} = buildScene();
        load(low);

        let previousX = labelX();

        for (let step = 1; step <= 5; step++) {
            camera.rotation = [step, 0, 0];
            scene.render();
            vi.advanceTimersByTime(100);

            expect(labelsShown()).toBe(true);
            expect(labelX()).not.toBe(previousX);
            previousX = labelX();
        }
    });

    it('places the labels by estimate while the globe moves and measures them at rest', () => {
        const {scene, camera, load, labelsShown} = buildScene();
        load(underestimated());
        expect(labelsShown()).toBe(true);

        for (let step = 1; step <= 5; step++) {
            camera.rotation = [step, 0, 0];
            scene.render();
            vi.advanceTimersByTime(100);
            expect(labelsShown()).toBe(false);
        }

        vi.advanceTimersByTime(100);
        expect(labelsShown()).toBe(true);
    });

    it('keeps the labels when it redraws an unchanged view', () => {
        const {scene, load, labelsShown} = buildScene();
        load(low);
        scene.render();

        expect(labelsShown()).toBe(true);
    });

    it('does not label a scene that has been destroyed', () => {
        const {scene, camera, load} = buildScene();
        load(low);
        camera.rotation = [5, 0, 0];
        scene.render();
        scene.destroy();

        expect(vi.getTimerCount()).toBe(0);
    });
});

describe('createGlobeScene geometry', () => {
    it('asks for detail only once the low resolution is too coarse', () => {
        const {scene, camera, load, onDetailNeeded} = buildScene();
        load(low);
        expect(onDetailNeeded).not.toHaveBeenCalled();

        camera.scale = 10;
        scene.render();
        expect(onDetailNeeded).toHaveBeenCalled();
    });

    it('draws the finer geometry when zoomed in, and the low resolution again after', () => {
        const {scene, camera, load, outline} = buildScene();
        load(low);
        const atRest = outline();

        camera.scale = 10;
        scene.render();
        const coarse = outline();

        scene.setResolutions(addResolution(low, 2, land(21)).resolutions);
        scene.render();
        expect(outline()).not.toBe(coarse);

        camera.scale = 1;
        scene.render();
        expect(outline()).toBe(atRest);
    });
});
