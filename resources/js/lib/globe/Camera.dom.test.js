import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import * as d3 from 'd3';
import {createCamera} from '@/lib/globe/Camera';

const MAX_SCALE = 10;
const SIZE = 400;

let svg;
let onChange;
let frames;

beforeEach(() => {
    // d3 binds its touch listeners only on a device that has touch.
    vi.stubGlobal('navigator', {maxTouchPoints: 5});

    // Frames run when a test says so, at the time it says.
    frames = new Map();
    let nextFrame = 1;
    vi.stubGlobal('requestAnimationFrame', callback => {
        frames.set(nextFrame, callback);
        return nextFrame++;
    });
    vi.stubGlobal('cancelAnimationFrame', id => frames.delete(id));

    // d3-zoom measures the element through SVG lengths, which jsdom lacks.
    svg = document.body.appendChild(document.createElementNS('http://www.w3.org/2000/svg', 'svg'));
    const length = {baseVal: {value: SIZE}};
    Object.defineProperties(svg, {width: {value: length}, height: {value: length}});

    onChange = vi.fn();
});

afterEach(() => {
    svg.remove();
    vi.unstubAllGlobals();
});

function attachedCamera() {
    const camera = createCamera({maxScale: MAX_SCALE});
    camera.attachTo(d3.select(svg), {onChange, getViewport: () => ({width: SIZE, height: SIZE})});

    return camera;
}

function runFrame(now = performance.now()) {
    const due = [...frames.values()];
    frames.clear();
    due.forEach(callback => callback(now));
}

/** Fingers on the globe, as `{identifier: [x, y]}`, and the events moving them sends. */
function createHand() {
    const down = new Map();

    function send(type, changed) {
        const event = new Event(type, {bubbles: true, cancelable: true});
        svg.dispatchEvent(Object.assign(event, {touches: [...down.values()], changedTouches: changed}));
    }

    function place(type, fingers) {
        const changed = Object.entries(fingers).map(([identifier, [clientX, clientY]]) => ({
            identifier: Number(identifier), clientX, clientY
        }));
        changed.forEach(touch => down.set(touch.identifier, touch));
        send(type, changed);
    }

    return {
        press: fingers => place('touchstart', fingers),
        move: fingers => place('touchmove', fingers),
        lift(...identifiers) {
            const changed = identifiers.map(identifier => down.get(identifier));
            identifiers.forEach(identifier => down.delete(identifier));
            send('touchend', changed);
        }
    };
}

function storedScale() {
    return d3.zoomTransform(svg).k;
}

describe('one finger', () => {
    it('rotates the globe without zooming it', () => {
        const camera = attachedCamera();
        const hand = createHand();

        hand.press({0: [200, 200]});
        hand.move({0: [260, 200]});

        expect(camera.rotation[0]).toBeGreaterThan(0);
        expect(camera.rotation[1]).toBeCloseTo(-30);
        expect(camera.scale).toBe(1);
        expect(onChange).toHaveBeenCalled();
    });

    it('leaves the globe spinning after a flick', () => {
        const camera = attachedCamera();
        const hand = createHand();

        hand.press({0: [200, 200]});
        hand.move({0: [260, 200]});
        hand.lift(0);
        const released = camera.rotation[0];
        runFrame();

        expect(camera.rotation[0]).toBeGreaterThan(released);
    });

    it('moves nothing when it only taps, even twice', () => {
        const camera = attachedCamera();
        const hand = createHand();

        for (let tap = 0; tap < 2; tap++) {
            hand.press({0: [200, 200]});
            hand.lift(0);
            runFrame();
        }

        expect(camera.rotation).toEqual([0, -30, 0]);
        expect(camera.scale).toBe(1);
        expect(svg.__transition).toBeUndefined();
    });

    it('stops a running animation and leaves d3-zoom at the scale it reached', () => {
        const camera = attachedCamera();
        const hand = createHand();

        camera.tweenTo({rotation: [90, 0, 0], scale: 5, duration: 1000});
        runFrame(performance.now() + 500);
        const reached = camera.scale;
        expect(reached).toBeGreaterThan(1);

        hand.press({0: [200, 200]});

        expect(camera.isAnimating()).toBe(false);
        expect(camera.scale).toBe(reached);
        expect(storedScale()).toBe(reached);
    });

    it('carries on from a view set while it is down', () => {
        const camera = attachedCamera();
        const hand = createHand();

        hand.press({0: [200, 200]});
        hand.move({0: [260, 200]});
        camera.setView({rotation: [90, 10, 0], scale: 3});
        expect(camera.rotation).toEqual([90, 10, 0]);

        hand.move({0: [261, 200]});
        expect(camera.rotation).toEqual([90, 10, 0]);
        expect(camera.scale).toBe(3);
    });
});

describe('two fingers', () => {
    it('zoom by as much as they spread, without rotating', () => {
        const camera = attachedCamera();
        const hand = createHand();

        hand.press({0: [150, 200], 1: [250, 200]});
        hand.move({0: [100, 200], 1: [300, 200]});

        expect(camera.scale).toBeCloseTo(2);
        expect(storedScale()).toBe(camera.scale);
        expect(camera.rotation).toEqual([0, -30, 0]);

        hand.lift(0, 1);
        runFrame();
        expect(camera.rotation).toEqual([0, -30, 0]);
    });

    it('stay within the zoom limits', () => {
        const camera = attachedCamera();
        const hand = createHand();

        hand.press({0: [199, 200], 1: [201, 200]});
        hand.move({0: [0, 200], 1: [400, 200]});
        expect(camera.scale).toBe(MAX_SCALE);

        hand.move({0: [199, 200], 1: [201, 200]});
        expect(camera.scale).toBe(1);
    });

    it('zoom when the second lands after the first has rotated', () => {
        const camera = attachedCamera();
        const hand = createHand();

        hand.press({0: [100, 200]});
        hand.move({0: [150, 200]});
        const rotated = camera.rotation;

        hand.press({1: [250, 200]});
        hand.move({1: [350, 200]});

        expect(camera.scale).toBeCloseTo(2);
        expect(camera.rotation).toEqual(rotated);
    });

    it.each([[0, 1], [1, 0]])('hand back to one without a jump when finger %i lifts', (lifted, kept) => {
        const camera = attachedCamera();
        const hand = createHand();
        const spread = {0: [100, 200], 1: [300, 200]};

        hand.press({0: [150, 200]});
        hand.press({1: [250, 200]});
        hand.move(spread);
        hand.lift(lifted);

        const [x, y] = spread[kept];
        hand.move({[kept]: [x + 1, y]});
        expect(camera.rotation).toEqual([0, -30, 0]);

        hand.move({[kept]: [x + 21, y]});
        expect(camera.rotation[0]).toBeGreaterThan(0);
        expect(camera.rotation[0]).toBeLessThan(15);
        expect(camera.scale).toBeCloseTo(2);
    });

    it('zoom from the scale an animation left behind', () => {
        const camera = attachedCamera();
        const hand = createHand();

        camera.tweenTo({scale: 3, duration: 1000});
        runFrame(performance.now() + 500);
        const reached = camera.scale;

        hand.press({0: [150, 200], 1: [250, 200]});
        hand.move({0: [125, 200], 1: [275, 200]});

        expect(camera.isAnimating()).toBe(false);
        expect(camera.scale).toBeCloseTo(reached * 1.5);
    });
});

describe('the mouse', () => {
    function mouse(type, target, clientX, clientY) {
        const event = new MouseEvent(type, {bubbles: true, cancelable: true, clientX, clientY});
        // jsdom refuses vitest's global window as the event's `view`, where
        // d3-drag listens for the rest of the gesture.
        Object.defineProperty(event, 'view', {value: window});
        target.dispatchEvent(event);
    }

    it('rotates by dragging, and leaves the globe spinning', () => {
        const camera = attachedCamera();

        mouse('mousedown', svg, 200, 200);
        mouse('mousemove', window, 260, 200);
        const dragged = camera.rotation[0];
        expect(dragged).toBeGreaterThan(0);
        expect(camera.scale).toBe(1);

        mouse('mouseup', window, 260, 200);
        runFrame();
        expect(camera.rotation[0]).toBeGreaterThan(dragged);
    });

    it('zooms with the wheel', () => {
        const camera = attachedCamera();

        svg.dispatchEvent(new WheelEvent('wheel', {deltaY: -500, bubbles: true, cancelable: true}));

        expect(camera.scale).toBeCloseTo(2);
        expect(camera.rotation).toEqual([0, -30, 0]);
    });
});
