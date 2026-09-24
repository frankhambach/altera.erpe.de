import {cross, dot} from '@/lib/geo/vector';

/**
 * Map a pointer position onto the unit sphere for trackball rotation.
 *
 * Points inside the globe's silhouette project onto the visible hemisphere;
 * points outside it are clamped to the rim (z = 0) so dragging past the edge
 * keeps spinning the globe instead of stalling.
 */
export function projectToSphere(x, y, {width, height, radius}) {
    const nx = (x - width / 2) / radius;
    const ny = (y - height / 2) / radius;
    const d = nx * nx + ny * ny;

    if (d > 1) {
        const s = 1 / Math.sqrt(d);
        return [nx * s, ny * s, 0];
    }

    return [nx, ny, Math.sqrt(1 - d)];
}

/**
 * The `[yaw, pitch, roll]` rotation in degrees that carries `v0` onto `v1`,
 * in the form `d3.geoOrthographic().rotate()` expects.
 */
export function rotationFromVectors(v0, v1) {
    const axis = cross(v0, v1);
    const angle = Math.acos(Math.max(-1, Math.min(1, dot(v0, v1))));
    const k = angle / Math.sqrt(dot(axis, axis) || 1);

    return [
        axis[1] * k * (180 / Math.PI),
        axis[0] * k * (180 / Math.PI),
        0
    ];
}
