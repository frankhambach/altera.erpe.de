import * as d3 from 'd3';
import {LABEL_VISIBILITY_MARGIN} from '@/lib/globe/culling';

const MIN_FONT_SIZE = 12;
const MAX_FONT_SIZE = 20;

/** Do two axis-aligned boxes overlap? */
function overlaps(a, b) {
    return !(a.x2 < b.x1 || a.x1 > b.x2 || a.y2 < b.y1 || a.y1 > b.y2);
}

/**
 * Polity names, placed so they do not collide.
 *
 * Every label is laid out again whenever the view has changed, because rotating
 * the globe changes which are visible, where they sit and how large their
 * polity appears. That is too slow to do while the globe is moving, so the
 * scene hides the layer until it rests.
 *
 * Placement is greedy in the order the data was given: the first label to
 * claim a patch of screen keeps it, and later ones that would overlap are
 * hidden rather than moved. Callers therefore sort the data by importance
 * before handing it over — the selected polity first, then by area.
 */
export function createLabelLayer(parentSelection) {
    const layer = parentSelection.append('g').attr('class', 'labels');

    return {
        /** Join the features to <text> elements, in placement priority order. */
        setData(features, {classFor}) {
            layer.selectAll('text')
                .data(features, feature => feature.properties.id)
                .join('text')
                .style('pointer-events', 'none')
                .text(feature => feature.properties.name)
                .attr('class', classFor);
        },

        /** Take the whole layer off the map until the next render. */
        hide() {
            layer.style('display', 'none');
        },

        render({projection, path, boundsById, isVisible, width, height, scale, maxScale}) {
            const placed = [];

            layer.style('display', null);

            // Below this on-screen area a polity is too small to label. The
            // threshold relaxes as the globe is zoomed in, so detail appears
            // gradually rather than all at once.
            const cutoffArea = Math.min(height, width);
            const minimumArea = cutoffArea + (cutoffArea - scale * cutoffArea) / (maxScale - 1);

            layer.selectAll('text').each(function (feature) {
                const element = d3.select(this);
                const bounds = boundsById.get(feature.properties.id);

                function hide() {
                    element.style('opacity', 0);
                }

                if (!isVisible(bounds, LABEL_VISIBILITY_MARGIN)) {
                    hide();
                    return;
                }

                const [[x0, y0], [x1, y1]] = path.bounds(feature);
                const area = (x1 - x0) * (y1 - y0);

                if (area < minimumArea) {
                    hide();
                    return;
                }

                const fontSize = Math.max(MIN_FONT_SIZE, Math.min(MAX_FONT_SIZE, (area * 2 / 5000) + MIN_FONT_SIZE));

                const [x, y] = projection(bounds.centerLonLat) || [];
                if (!x || !y) {
                    hide();
                    return;
                }

                const labelWidth = element.text().length * fontSize;
                const box = {
                    x1: x - labelWidth / 2,
                    x2: x + labelWidth / 2,
                    y1: y - fontSize / 2,
                    y2: y + fontSize / 2
                };

                // TODO: try again with a smaller font instead of giving up.
                if (placed.some(other => overlaps(box, other))) {
                    hide();
                    return;
                }

                element
                    .attr('x', x)
                    .attr('y', y)
                    .attr('font-size', fontSize)
                    .style('opacity', 1);

                placed.push(box);
            });
        }
    };
}
