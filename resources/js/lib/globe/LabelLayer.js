import {dot} from '@/lib/geo/vector';
import {LABEL_VISIBILITY_MARGIN} from '@/lib/globe/culling';

const MIN_FONT_SIZE = 12;
const MAX_FONT_SIZE = 20;

/** Do two axis-aligned boxes overlap? */
function overlaps(a, b) {
    return !(a.x2 < b.x1 || a.x1 > b.x2 || a.y2 < b.y1 || a.y1 > b.y2);
}

/**
 * Estimate the screen area of a polity's bounding box without projecting it.
 *
 * `faceArea` is the box seen face-on on a globe of radius 1. Away from the
 * centre of the view the polity is foreshortened towards the rim by the cosine
 * of its angle from there, so the box shrinks by about that much.
 */
export function estimateArea(bounds, {viewVector, radius}) {
    return bounds.faceArea * radius * radius * Math.max(0, dot(viewVector, bounds.center));
}

/**
 * Polity names, placed so they do not collide.
 *
 * Every label is laid out again on each render, because moving the globe
 * changes which are visible, where they sit and how large their polity
 * appears. How large is estimated (see `estimateArea`) rather than measured
 * from the projected outline, which would cost about as much as drawing the
 * globe; the estimate takes a few multiplications per polity. It agrees with
 * the box around the projected outline to within about a tenth for most
 * polities. Long and scattered ones differ most, and there the projected box
 * overstates how much land they cover anyway.
 *
 * Font sizes are whole pixels. A label whose polity grows or shrinks a little
 * keeps its size until it crosses the next pixel, so the browser does not lay
 * out its text again on every frame.
 *
 * Labels that are not placed get `display: none`. A transparent label would
 * still be laid out by the browser whenever the globe is redrawn, and with
 * over a thousand of them that costs several milliseconds a frame.
 *
 * Placement is greedy in the order the data was given: the first label to
 * claim a patch of screen keeps it, and later ones that would overlap are
 * hidden rather than moved. Callers therefore sort the data by importance
 * before handing it over — the selected polity first, then by area.
 */
export function createLabelLayer(parentSelection) {
    const layer = parentSelection.append('g').attr('class', 'labels');

    // The <text> elements with their features, in placement order.
    let items = [];

    // Elements currently shown, with the font size each was given. Only these
    // and the newly placed ones are written to, so a layout costs little more
    // than the labels it shows.
    let shown = new Map();

    return {
        /** Join the features to <text> elements, in placement priority order. */
        setData(features, {classFor}) {
            const texts = layer.selectAll('text')
                .data(features, feature => feature.properties.id)
                .join(enter => enter.append('text').style('display', 'none'))
                .style('pointer-events', 'none')
                .text(feature => feature.properties.name)
                .attr('class', classFor);

            const data = texts.data();

            items = texts.nodes().map((element, index) => ({
                element,
                feature: data[index],
                length: element.textContent.length
            }));
        },

        /** `scale` is the camera's zoom, `radius` the globe's in pixels. */
        render({projection, boundsById, isVisible, viewVector, width, height, scale, maxScale, radius}) {
            const placed = [];
            const nextShown = new Map();

            // Below this on-screen area a polity is too small to label. The
            // threshold relaxes as the globe is zoomed in, so detail appears
            // gradually rather than all at once.
            const cutoffArea = Math.min(height, width);
            const minimumArea = cutoffArea + (cutoffArea - scale * cutoffArea) / (maxScale - 1);

            for (const {element, feature, length} of items) {
                const bounds = boundsById.get(feature.properties.id);

                if (!bounds || !isVisible(bounds, LABEL_VISIBILITY_MARGIN)) continue;

                const area = estimateArea(bounds, {viewVector, radius});
                if (area < minimumArea) continue;

                const fontSize = Math.round(Math.max(MIN_FONT_SIZE, Math.min(MAX_FONT_SIZE, (area * 2 / 5000) + MIN_FONT_SIZE)));

                const [x, y] = projection(bounds.centerLonLat) || [];
                if (!x || !y) continue;

                const labelWidth = length * fontSize;
                const box = {
                    x1: x - labelWidth / 2,
                    x2: x + labelWidth / 2,
                    y1: y - fontSize / 2,
                    y2: y + fontSize / 2
                };

                // TODO: try again with a smaller font instead of giving up.
                if (placed.some(other => overlaps(box, other))) continue;

                element.setAttribute('x', x);
                element.setAttribute('y', y);

                const shownSize = shown.get(element);

                if (shownSize !== fontSize) {
                    element.setAttribute('font-size', fontSize);
                }

                if (shownSize === undefined) {
                    element.style.display = '';
                }

                placed.push(box);
                nextShown.set(element, fontSize);
            }

            for (const element of shown.keys()) {
                if (!nextShown.has(element)) {
                    element.style.display = 'none';
                }
            }

            shown = nextShown;
        }
    };
}
