/**
 * Base scale (globe radius in pixels at zoom level 1).
 *
 * NOTE: this deliberately measures the browser window rather than the map
 * container. The globe therefore keeps its size when the container shrinks to
 * make room for the detail panel, instead of scaling down with it. Callers
 * used to pass their container's width/height here, but those arguments were
 * never read; the signature now reflects what the function actually does.
 */
export function getBaseScale() {
    const viewportWidth = window.innerWidth;
    const viewportHeight = window.innerHeight;
    return Math.min(viewportWidth, viewportHeight) / 2.2;
}
