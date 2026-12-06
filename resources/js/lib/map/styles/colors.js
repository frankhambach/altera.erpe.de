import shadeBlendColor from 'shade-blend-color';

// The package is CommonJS and puts its function on `exports.default`. In an
// ES module package, a default import of CommonJS is the whole
// `module.exports`, as in Node, so the function sits one level down.
// Bundlers that still honour `__esModule` hand over the function itself.
const pSBC = shadeBlendColor.default ?? shadeBlendColor;

/** Fill of a polity that is not currently highlighted. */
export const DEFAULT_POLITY_COLOR = '#EBF3F9';

/** Blend towards the default fill: 0 keeps the group colour, 1 washes it out. */
export const GROUP_TINT = 0.666;
export const SUB_GROUP_TINT = 0.333;

/**
 * Black or white, whichever stays legible on `color`.
 *
 * Accepts a six-digit hex colour with or without a leading `#`.
 * @see https://stackoverflow.com/questions/3942878/how-to-decide-font-color-in-white-or-black-depending-on-background-color
 */
export function contrastingTextColor(color) {
    const hex = color.startsWith('#') ? color.slice(1) : color;
    const red = parseInt(hex.substring(0, 2), 16);
    const green = parseInt(hex.substring(2, 4), 16);
    const blue = parseInt(hex.substring(4, 6), 16);

    return (red * 0.299 + green * 0.587 + blue * 0.114) > 186 ? '#000000' : '#ffffff';
}

/** Mix a group's colour towards the default polity fill. */
export function tint(color, amount, base = DEFAULT_POLITY_COLOR) {
    return pSBC(amount, `#${color}`, base);
}
