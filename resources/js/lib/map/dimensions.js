/**
 * The ways the map can be coloured.
 *
 * One list, so the switcher's options and the name used elsewhere in the UI
 * cannot drift apart. `groupName` is what a group is called under that
 * dimension: language families, regions, and so on. The default view's value
 * is `federations`; its label stays editorial.
 */
export const DIMENSIONS = [
    {value: 'federations', label: 'Countries', groupName: 'Federations'},
    {value: 'regions', label: 'Regions', groupName: 'Regions'},
    {value: 'languages', label: 'Languages', groupName: 'Language Families'},
    {value: 'scripts', label: 'Scripts', groupName: 'Scripts'},
    // Present in the data and handled by the tooltip, but not offered yet.
    {value: 'religions', label: 'Religions', groupName: 'Religions', available: false}
];

/** The dimensions the switcher offers. */
export const SELECTABLE_DIMENSIONS = DIMENSIONS.filter(dimension => dimension.available !== false);

/** What a group is called under `value`, for labelling the UI. */
export function groupNameFor(value) {
    return DIMENSIONS.find(dimension => dimension.value === value)?.groupName ?? 'Federations';
}
