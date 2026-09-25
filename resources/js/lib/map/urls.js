/**
 * URLs for the explore routes.
 *
 * These mirror routes/web.php:
 *   /explore/globe
 *   /explore/globe/with/{aspect}
 *   /explore/country/{slug}
 *   /explore/country/{slug}/on/globe/with/{aspect}
 *
 * 'countries' is the map's default view and has no aspect segment of its own.
 */

export const DEFAULT_ASPECT = 'countries';

function hasAspectSegment(aspect) {
    return Boolean(aspect) && aspect !== DEFAULT_ASPECT;
}

/** The globe on its own, optionally coloured by `aspect`. */
export function globeUrl(aspect) {
    return hasAspectSegment(aspect)
        ? `/explore/globe/with/${aspect}`
        : '/explore/globe';
}

/** The globe focused on one territory, optionally coloured by `aspect`. */
export function countryUrl(slug, aspect) {
    return hasAspectSegment(aspect)
        ? `/explore/country/${slug}/on/globe/with/${aspect}`
        : `/explore/country/${slug}`;
}
