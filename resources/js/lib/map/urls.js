/**
 * URLs for the explore routes.
 *
 * These mirror routes/web.php:
 *   /explore/globe
 *   /explore/globe/with/{dimension}
 *   /explore/country/{slug}
 *   /explore/country/{slug}/on/globe/with/{dimension}
 *
 * 'federations' is the map's default view and has no dimension segment of its own.
 */

export const DEFAULT_DIMENSION = 'federations';

function hasDimensionSegment(dimension) {
    return Boolean(dimension) && dimension !== DEFAULT_DIMENSION;
}

/** The globe on its own, optionally coloured by `dimension`. */
export function globeUrl(dimension) {
    return hasDimensionSegment(dimension)
        ? `/explore/globe/with/${dimension}`
        : '/explore/globe';
}

/** The globe focused on one polity, optionally coloured by `dimension`. */
export function polityUrl(slug, dimension) {
    return hasDimensionSegment(dimension)
        ? `/explore/country/${slug}/on/globe/with/${dimension}`
        : `/explore/country/${slug}`;
}
