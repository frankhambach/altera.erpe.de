/**
 * Minimal 3-vector helpers for unit vectors on the globe.
 *
 * Vectors are plain `[x, y, z]` arrays in the same right-handed frame D3's
 * spherical projections use: +x towards (0°E, 0°N), +z towards the north pole.
 */

export function dot(a, b) {
    return a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
}

export function cross(a, b) {
    return [
        a[1] * b[2] - a[2] * b[1],
        a[2] * b[0] - a[0] * b[2],
        a[0] * b[1] - a[1] * b[0]
    ];
}

/** Convert a `[longitude, latitude]` pair in degrees to a unit vector. */
export function lonLatToVector([lon, lat]) {
    const λ = lon * Math.PI / 180;
    const φ = lat * Math.PI / 180;

    const cosφ = Math.cos(φ);

    return [
        cosφ * Math.cos(λ),
        cosφ * Math.sin(λ),
        Math.sin(φ)
    ];
}
