import {contrastingTextColor} from '@/lib/map/styles/colors';

/** Seconds a multi-group colour is held before fading to the next one. */
export const MULTI_GROUP_COLOR_SECONDS = 2;
/** Seconds spent fading between two multi-group colours. */
export const MULTI_GROUP_TRANSITION_SECONDS = 0.5;

const STEP_SECONDS = MULTI_GROUP_COLOR_SECONDS + MULTI_GROUP_TRANSITION_SECONDS;

/** Total cycle length, in seconds, for an animation over `colorCount` colours. */
export function cycleDuration(colorCount) {
    return colorCount * STEP_SECONDS;
}

/**
 * Keyframes cycling `colors` as a background, with a legible text colour.
 *
 * Each colour is held flat for MULTI_GROUP_COLOR_SECONDS and then allowed to
 * interpolate into the next one, so the result reads as a slideshow rather
 * than a continuous blend. `alpha` is appended to every colour, letting a
 * caller reuse one palette at a different opacity.
 */
export function createKeyframes(name, colors, alpha = '') {
    const secondPercentage = 100 / (colors.length * STEP_SECONDS);
    const steps = colors.map(color => ({
        backgroundColor: color,
        textColor: contrastingTextColor(color)
    }));

    const keyframes = steps.map((step, index) => {
        const start = index * secondPercentage * STEP_SECONDS;
        const end = start + secondPercentage * MULTI_GROUP_COLOR_SECONDS;
        const declaration = `background-color: ${step.backgroundColor}${alpha}; color: ${step.textColor};`;
        return `${start}% { ${declaration} } ${end}% { ${declaration} }`;
    });

    keyframes.push(`100% { background-color: ${steps[0].backgroundColor}${alpha}; color: ${steps[0].textColor}; }`);

    return `@keyframes ${name} {${keyframes.join(' ')}}`;
}

/** As `createKeyframes`, but animating a single border-colour property. */
export function createBorderKeyframes(name, colors, propertyName) {
    const secondPercentage = 100 / (colors.length * STEP_SECONDS);

    const keyframes = colors.map((color, index) => {
        const start = index * secondPercentage * STEP_SECONDS;
        const end = start + secondPercentage * MULTI_GROUP_COLOR_SECONDS;
        return `${start}% { ${propertyName}: ${color}; } ${end}% { ${propertyName}: ${color}; }`;
    });

    keyframes.push(`100% { ${propertyName}: ${colors[0]}; }`);

    return `@keyframes ${name} {${keyframes.join(' ')}}`;
}
