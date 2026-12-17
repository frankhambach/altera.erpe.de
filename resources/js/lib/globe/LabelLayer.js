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
 * Every label is laid out again whenever the view has changed, because rotating
 * the globe changes which are visible, where they sit and how large their
 * polity appears. There are two ways to measure how large that is:
 *
 * - `exact` projects each visible polity's outline and takes its bounding box.
 *   That costs about as much as drawing the globe, so it only runs at rest.
 * - `estimate` scales a box measured once per geometry (see `estimateArea`),
 *   a few multiplications per polity, cheap enough for every frame while the
 *   globe moves. It agrees with the exact box to within about a tenth for most
 *   polities; long and scattered ones differ most. A label keeps its font
 *   size until the globe rests.
 *
 * Both share the anchor, the projected centre of the polity, so a label does
 * not move when the globe comes to rest; at most it changes size slightly or
 * trades places with a neighbour.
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

        /**
         * `scale` is the camera's zoom, `radius` the globe's in pixels and
         * `measure` either 'exact' or 'estimate'.
         */
        render({projection, path, boundsById, isVisible, viewVector, width, height, scale, maxScale, radius, measure = 'exact'}) {
            const placed = [];
            const nextShown = new Map();

            // Below this on-screen area a polity is too small to label. The
            // threshold relaxes as the globe is zoomed in, so detail appears
            // gradually rather than all at once.
            const cutoffArea = Math.min(height, width);
            const minimumArea = cutoffArea + (cutoffArea - scale * cutoffArea) / (maxScale - 1);

            function areaOf(feature, bounds) {
                if (measure === 'estimate') {
                    return estimateArea(bounds, {viewVector, radius});
                }

                const [[x0, y0], [x1, y1]] = path.bounds(feature);

                return (x1 - x0) * (y1 - y0);
            }

            for (const {element, feature, length} of items) {
                const bounds = boundsById.get(feature.properties.id);

                if (!bounds || !isVisible(bounds, LABEL_VISIBILITY_MARGIN)) continue;

                const area = areaOf(feature, bounds);
                if (area < minimumArea) continue;

                // While the globe moves, a label keeps the size it appeared
                // with. Its estimate changes a little on every frame, and each
                // new size would make the browser lay out the text again.
                const keptSize = measure === 'estimate' ? shown.get(element) : undefined;
                const fontSize = keptSize
                    ?? Math.max(MIN_FONT_SIZE, Math.min(MAX_FONT_SIZE, (area * 2 / 5000) + MIN_FONT_SIZE));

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

                if (keptSize === undefined) {
                    element.setAttribute('font-size', fontSize);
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
