import {dot} from '@/lib/geo/vector';

/**
 * Labels need more clearance than shapes.
 *
 * A territory is worth drawing the moment any sliver of it rounds the horizon,
 * but a label sitting right on the edge is unreadable and its anchor point is
 * badly distorted, so labels are dropped while still well inside the rim.
 */
export const LABEL_VISIBILITY_MARGIN = 0.25;

/**
 * Build a visibility test for the current view.
 *
 * Each feature carries a precomputed spherical cap (see lib/geo/featureBounds).
 * Comparing that cap against the visible hemisphere rejects most of the world
 * with a dot product, which is what makes redrawing at sixty frames a second
 * affordable — only a couple of thousand features, and most are facing away.
 *
 * Features with no cap, such as the graticule, are always considered visible.
 */
export function createVisibilityTest({viewVector, cosVisible, sinVisible}) {
    return function isVisible(bounds, margin = 0) {
        if (!bounds) return true;

        const alignment = dot(viewVector, bounds.center);

        // Entirely behind the globe.
        if (alignment - bounds.cosLimit < margin) return false;

        // Outside the slice of the sphere the viewport actually covers.
        const limit = cosVisible * bounds.cosRadius - sinVisible * bounds.sinRadius;

        return alignment >= limit;
    };
}
