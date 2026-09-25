import * as d3 from 'd3';
import {projectToSphere, rotationFromVectors} from '@/lib/geo/trackball';
import {getBaseScale} from '@/lib/geo/viewport';

/** How much of its speed a flick keeps each frame after the pointer is released. */
const INERTIA_DAMPING = 0.6;
/** Below this speed, in degrees per frame, the spin is considered stopped. */
const INERTIA_CUTOFF = 0.01;

/**
 * The globe's camera: where it is pointed and how far it is zoomed in.
 *
 * This state deliberately lives outside React. Dragging, zooming, the spin
 * that follows a flick, and the focus animations all mutate it up to once per
 * frame; routing that through React state would re-render the tree sixty times
 * a second. The camera instead owns the values, and calls `onChange` so the
 * renderer can redraw.
 *
 * One object owns everything that can move the globe, which means `stop()` can
 * genuinely stop it: previously a spin and an animation were cancelled through
 * separate paths, so grabbing the globe mid-focus left the animation running
 * underneath the drag.
 */
export function createCamera({maxScale, rotation = [0, -30, 0], scale = 1}) {
    let currentRotation = rotation;
    let currentScale = scale;

    // Supplied by attachTo, which the render effect calls on every run so these
    // always point at the current renderer rather than a stale closure.
    let onChange = () => {};
    let getViewport = () => ({width: 0, height: 0});

    let selection = null;
    let zoom = null;

    let inertiaFrame = null;
    let tweenFrame = null;

    // Trackball working state: drag origin, previous point, rotation at grab.
    let dragOrigin = null;
    let previousPoint = null;
    let rotationAtGrab = null;
    let velocity = [0, 0];

    function pointerToSphere(x, y) {
        const {width, height} = getViewport();

        return projectToSphere(x, y, {
            width,
            height,
            radius: getBaseScale() * currentScale
        });
    }

    function cancelInertia() {
        if (inertiaFrame) {
            cancelAnimationFrame(inertiaFrame);
            inertiaFrame = null;
        }
    }

    function cancelTween() {
        if (tweenFrame) {
            cancelAnimationFrame(tweenFrame);
            tweenFrame = null;
        }
    }

    /** Cancel any spin and any running animation. */
    function stop() {
        cancelInertia();
        cancelTween();
    }

    /**
     * Hand the current zoom level back to d3-zoom.
     *
     * d3-zoom keeps its own transform, and anything that sets the scale behind
     * its back leaves it stale — the next wheel tick would then jump from
     * whatever it last remembered.
     */
    function syncZoomTransform() {
        if (selection && zoom) {
            selection.call(zoom.transform, d3.zoomIdentity.scale(currentScale));
        }
    }

    function startInertia() {
        function step() {
            velocity = [velocity[0] * INERTIA_DAMPING, velocity[1] * INERTIA_DAMPING];

            if (Math.abs(velocity[0]) < INERTIA_CUTOFF && Math.abs(velocity[1]) < INERTIA_CUTOFF) {
                inertiaFrame = null;
                return;
            }

            currentRotation = [
                currentRotation[0] + velocity[0],
                currentRotation[1] + velocity[1],
                0
            ];

            onChange();
            inertiaFrame = requestAnimationFrame(step);
        }

        inertiaFrame = requestAnimationFrame(step);
    }

    return {
        get rotation() {
            return currentRotation;
        },

        get scale() {
            return currentScale;
        },

        /** True while a focus or expand animation is running. */
        isAnimating() {
            return tweenFrame !== null;
        },

        stop,

        /**
         * Bind drag and zoom to an SVG selection and point the camera at a
         * renderer. Safe to call again when the render effect re-runs.
         */
        attachTo(svgSelection, options) {
            selection = svgSelection;
            onChange = options.onChange;
            getViewport = options.getViewport;

            zoom = d3.zoom()
                .scaleExtent([1, maxScale])
                .on('zoom', event => {
                    currentScale = event.transform.k;
                    onChange();
                });

            const drag = d3.drag()
                .on('start', event => {
                    // Grabbing the globe takes it over completely: this cancels
                    // a running focus animation as well as any spin, so the two
                    // cannot write the rotation on alternating frames.
                    stop();
                    dragOrigin = pointerToSphere(event.x, event.y);
                    previousPoint = dragOrigin;
                    rotationAtGrab = currentRotation.slice();
                    velocity = [0, 0];
                })
                .on('drag', event => {
                    const point = pointerToSphere(event.x, event.y);
                    const delta = rotationFromVectors(dragOrigin, point);

                    currentRotation = [
                        rotationAtGrab[0] + delta[0],
                        rotationAtGrab[1] + delta[1],
                        0
                    ];

                    // Speed comes from the last step only, not the whole drag,
                    // so the flick follows the pointer's parting direction.
                    velocity = rotationFromVectors(previousPoint, point).slice(0, 2);
                    previousPoint = point;

                    onChange();
                })
                .on('end', () => startInertia());

            svgSelection
                .call(drag)
                .call(zoom);
        },

        /** Jump straight to a view, with no animation. */
        setView({rotation: nextRotation, scale: nextScale}) {
            stop();

            if (nextRotation !== undefined) currentRotation = nextRotation;
            if (nextScale !== undefined) currentScale = nextScale;

            syncZoomTransform();
        },

        /**
         * Animate towards a view over `duration` ms.
         *
         * Anything that merely moves alongside the camera, such as the panel
         * height, runs as its own animation rather than riding on this one —
         * otherwise cancelling the camera would freeze the layout half-open.
         */
        tweenTo({rotation: targetRotation, scale: targetScale, duration}) {
            stop();

            const interpolateRotation = targetRotation === undefined
                ? null
                : d3.interpolate(currentRotation, targetRotation);
            const interpolateScale = targetScale === undefined
                ? null
                : d3.interpolate(currentScale, targetScale);

            const start = performance.now();

            function animate(now) {
                // rAF reports the frame's start time, which can predate `start`.
                // Clamping keeps the interpolation from overshooting its range.
                const t = Math.max(0, Math.min(1, (now - start) / duration));

                if (interpolateRotation) currentRotation = interpolateRotation(t);
                if (interpolateScale) currentScale = interpolateScale(t);

                onChange();

                if (t === 1) {
                    syncZoomTransform();
                    tweenFrame = null;
                } else {
                    tweenFrame = requestAnimationFrame(animate);
                }
            }

            tweenFrame = requestAnimationFrame(animate);
        }
    };
}
